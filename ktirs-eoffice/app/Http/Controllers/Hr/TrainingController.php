<?php

namespace App\Http\Controllers\Hr;

use App\Enums\NominationStatus;
use App\Enums\StaffStatus;
use App\Enums\TrainingKind;
use App\Enums\TrainingProgrammeStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\StaffRecord;
use App\Models\TrainingNomination;
use App\Models\TrainingPlan;
use App\Models\TrainingProgramme;
use App\Models\User;
use App\Services\Hr\TrainingService;
use App\Support\Attachments;
use App\Support\HrAccess;
use App\Support\TrainingAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The training plan and its programmes, nominations and reports back. */
class TrainingController extends Controller
{
    public function __construct(private TrainingService $service) {}

    /** The year's programmes, with the plan's standing. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $year = $request->integer('year') ?: (int) today()->year;
        abort_unless($year >= 2000 && $year <= 2100, 404);
        $plan = TrainingPlan::where('year', $year)->first();
        $manager = TrainingAccess::isManager($user);
        $programmes = $plan ? $plan->programmes()->when(! $manager && ! TrainingAccess::seesAll($user),
            fn ($q) => $q->whereIn('status', [TrainingProgrammeStatus::Open->value, TrainingProgrammeStatus::Completed->value]))
            ->withCount(['nominations as taken' => fn ($q) => $q->whereIn('status', $this->placeStatuses())])->get() : collect();
        $mine = TrainingNomination::where('user_id', $user->id)->whereIn('training_programme_id', $programmes->pluck('id'))->get()->keyBy('training_programme_id');

        return view('hr.training.index', [
            'year' => $year, 'plan' => $plan?->load('events.user', 'approver', 'submitter'), 'programmes' => $programmes, 'mine' => $mine, 'manager' => $manager,
            'years' => TrainingPlan::orderByDesc('year')->pluck('year')->push((int) today()->year)->push((int) today()->year + 1)->unique()->sortDesc()->values(),
            'waiting' => TrainingAccess::scopeNominations(TrainingNomination::query(), $user)->where(fn ($q) => $q
                ->when($manager, fn ($m) => $m->whereIn('status', [NominationStatus::Nominated->value, NominationStatus::Reported->value]))
                ->orWhere(fn ($r) => $r->where('status', NominationStatus::Requested->value)->where('recommender_id', $user->id)))->count(),
        ]);
    }

    public function plan(TrainingPlan $plan): RedirectResponse
    {
        return redirect()->route('hr.training.index', ['year' => $plan->year]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', 'between:'.(today()->year - 1).','.(today()->year + 2)]]);
        $plan = $this->service->plan((int) $data['year'], $request->user());

        return redirect()->route('hr.training.index', ['year' => $plan->year])->with('status', 'Training plan '.$plan->year.' started. Add its programmes.');
    }

    public function submitPlan(Request $request, TrainingPlan $plan): RedirectResponse
    {
        $this->service->submitPlan($plan, $request->user());

        return back()->with('status', 'Plan sent to the Executive Chairman.');
    }

    public function decidePlan(Request $request, TrainingPlan $plan): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:approve,return'], 'note' => ['nullable', 'required_if:action,return', 'string', 'max:2000']],
            ['note.required_if' => 'Say what should change.']);
        $data['action'] === 'approve' ? $this->service->approvePlan($plan, $data['note'] ?? null, $request->user())
            : $this->service->returnPlan($plan, $data['note'], $request->user());

        return back()->with('status', $data['action'] === 'approve' ? 'Plan approved. Heads of department have been told to nominate staff.' : 'Plan returned to HR.');
    }

    public function create(Request $request): View
    {
        abort_unless(TrainingAccess::isManager($request->user()), 403);
        $plan = TrainingPlan::where('year', $request->integer('year') ?: today()->year)->firstOrFail();

        return view('hr.training.form', ['programme' => new TrainingProgramme(['kind' => TrainingKind::InHouse]), 'plan' => $plan] + $this->formData());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['training_plan_id' => ['required', 'integer', 'exists:training_plans,id']]);
        $programme = $this->service->saveProgramme(null, TrainingPlan::findOrFail($data['training_plan_id']), $data, $request->user());

        return redirect()->route('hr.training.programmes.show', $programme)->with('status', $programme->title.' added to the plan.');
    }

    public function show(Request $request, TrainingProgramme $programme): View
    {
        $user = $request->user();
        $manager = TrainingAccess::isManager($user);
        abort_unless($manager || TrainingAccess::seesAll($user) || in_array($programme->status, [TrainingProgrammeStatus::Open, TrainingProgrammeStatus::Completed], true), 404);
        $programme->load('plan', 'coordinator', 'events.user');
        $nominations = TrainingAccess::scopeNominations($programme->nominations()->getQuery(), $user)->with('staff.directorate', 'recommender')->get()
            ->sortBy(fn ($n) => [$n->status->holdsPlace() ? 0 : 1, $n->staff?->surname]);
        $nominable = $programme->status === TrainingProgrammeStatus::Open && ! $programme->hasStarted()
            ? $this->nominable($user)->whereNotIn('id', $programme->nominations()->whereNotIn('status', [NominationStatus::Declined->value, NominationStatus::Withdrawn->value])->pluck('staff_record_id'))
                ->rollOrder()->get(['id', 'title', 'surname', 'first_name', 'other_names', 'file_number', 'designation'])
            : collect();

        return view('hr.training.show', [
            'programme' => $programme, 'nominations' => $nominations, 'manager' => $manager, 'nominable' => $nominable,
            'own' => TrainingNomination::where('training_programme_id', $programme->id)->where('user_id', $user->id)->first(),
            'canAsk' => $user->staffRecord !== null && $programme->status === TrainingProgrammeStatus::Open && ! $programme->hasStarted(),
            'taken' => $programme->placesTaken(),
            'attendance' => $manager && $programme->status === TrainingProgrammeStatus::Open && $programme->hasStarted()
                ? $programme->nominations()->where('status', NominationStatus::Approved->value)->with('staff')->get() : collect(),
        ]);
    }

    public function edit(Request $request, TrainingProgramme $programme): View
    {
        abort_unless(TrainingAccess::isManager($request->user()), 403);

        return view('hr.training.form', ['programme' => $programme, 'plan' => $programme->plan] + $this->formData());
    }

    public function update(Request $request, TrainingProgramme $programme): RedirectResponse
    {
        $data = $request->validate($this->rules());
        $this->service->saveProgramme($programme, $programme->plan, $data, $request->user());

        return redirect()->route('hr.training.programmes.show', $programme)->with('status', 'Programme saved.');
    }

    public function destroy(Request $request, TrainingProgramme $programme): RedirectResponse
    {
        $year = $programme->plan->year;
        $this->service->removeProgramme($programme, $request->user());

        return redirect()->route('hr.training.index', ['year' => $year])->with('status', 'Programme removed from the plan.');
    }

    public function cancel(Request $request, TrainingProgramme $programme): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $this->service->cancelProgramme($programme, $data['note'], $request->user());

        return back()->with('status', 'Programme cancelled. Those nominated have been told.');
    }

    public function ask(Request $request, TrainingProgramme $programme): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:2000']]);
        $n = $this->service->request($programme, $data['reason'] ?? null, $request->user());

        return redirect()->route('hr.training.nominations.show', $n)->with('status', 'Request sent.');
    }

    public function nominate(Request $request, TrainingProgramme $programme): RedirectResponse
    {
        $data = $request->validate(['staff_record_id' => ['required', 'integer', 'exists:staff_records,id'], 'reason' => ['nullable', 'string', 'max:2000']], [], ['staff_record_id' => 'officer']);
        $n = $this->service->nominate($programme, StaffRecord::findOrFail($data['staff_record_id']), $data['reason'] ?? null, $request->user());

        return back()->with('status', $n->staff->displayName().' nominated.');
    }

    public function attendance(Request $request, TrainingProgramme $programme): RedirectResponse
    {
        $data = $request->validate(['marks' => ['required', 'array'], 'marks.*' => ['nullable', 'in:attended,absent']]);
        $n = $this->service->attendance($programme, $data['marks'], $request->user());

        return back()->with('status', 'Attendance recorded for '.$n.' '.($n === 1 ? 'officer' : 'officers').'.');
    }

    // Nominations

    public function nominations(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate(['status' => ['nullable', 'string', 'in:to_me,mine,open,all,'.implode(',', array_keys(NominationStatus::options()))]]);
        $manager = TrainingAccess::isManager($user);
        $heads = HrAccess::headsAny($user);
        $status = $filters['status'] ?? ($manager || $heads ? 'to_me' : 'mine');
        $list = TrainingAccess::scopeNominations(TrainingNomination::query(), $user)
            ->when($status === 'to_me', fn ($q) => $q->where(fn ($w) => $w
                ->when($manager, fn ($m) => $m->whereIn('status', [NominationStatus::Nominated->value, NominationStatus::Reported->value]))
                ->orWhere(fn ($r) => $r->where('status', NominationStatus::Requested->value)->where('recommender_id', $user->id))))
            ->when($status === 'mine', fn ($q) => $q->where('user_id', $user->id))
            ->when($status === 'open', fn ($q) => $q->whereIn('status', [NominationStatus::Requested->value, NominationStatus::Nominated->value, NominationStatus::Approved->value,
                NominationStatus::Attended->value, NominationStatus::Reported->value]))
            ->when(! in_array($status, ['to_me', 'mine', 'open', 'all'], true), fn ($q) => $q->where('status', $status))
            ->with('programme', 'staff.directorate')->latest('id')->paginate(30)->withQueryString();

        return view('hr.training.nominations', [
            'list' => $list, 'filters' => ['status' => $status], 'statuses' => NominationStatus::options(), 'manager' => $manager, 'heads' => $heads,
            'record' => $user->staffRecord?->history()->where('kind', 'training')->orderByDesc('event_date')->get() ?? collect(),
        ]);
    }

    public function nomination(Request $request, TrainingNomination $nomination): View
    {
        $user = $request->user();
        abort_unless(TrainingAccess::canSeeNomination($user, $nomination), 403);
        $nomination->load('programme', 'staff.directorate', 'staff.department', 'requester', 'recommender', 'decider', 'events.user', 'attachments');

        return view('hr.training.nomination', [
            'n' => $nomination,
            'can' => [
                'recommend' => TrainingAccess::canRecommend($user, $nomination), 'decide' => TrainingAccess::canDecide($user, $nomination),
                'withdraw' => TrainingAccess::canWithdraw($user, $nomination), 'report' => TrainingAccess::canReport($user, $nomination),
                'review' => TrainingAccess::canAcceptReport($user, $nomination),
            ],
        ]);
    }

    public function recommend(Request $request, TrainingNomination $nomination): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:recommend,decline'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->service->recommend($nomination, $data['action'] === 'recommend', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['action'] === 'recommend' ? 'Recommended. HR has been told.' : 'Not recommended. The officer has been told.');
    }

    public function decide(Request $request, TrainingNomination $nomination): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:approve,decline'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->service->decide($nomination, $data['action'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['action'] === 'approve' ? 'Approved to attend.' : 'Not approved.');
    }

    public function withdraw(Request $request, TrainingNomination $nomination): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $this->service->withdraw($nomination, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Withdrawn.');
    }

    public function report(Request $request, TrainingNomination $nomination): RedirectResponse
    {
        $data = $request->validate(['report' => ['required', 'string', 'max:10000']] + Attachments::rules(), Attachments::messages());
        $this->service->report($nomination, $data['report'], $request->user(), $request->file('attachments') ?? []);

        return back()->with('status', 'Report sent to HR.');
    }

    public function review(Request $request, TrainingNomination $nomination): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:accept,return'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->service->reviewReport($nomination, $data['action'] === 'accept', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['action'] === 'accept' ? 'Report accepted; the training is on the HR record.' : 'Report returned.');
    }

    public function attachment(Request $request, TrainingNomination $nomination, Attachment $attachment): Response
    {
        abort_unless(TrainingAccess::canSeeNomination($request->user(), $nomination), 403);
        abort_unless($attachment->attachable_type === $nomination->getMorphClass() && (int) $attachment->attachable_id === $nomination->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // Shared

    /** @return string[] */
    private function placeStatuses(): array
    {
        return array_values(array_map(fn ($s) => $s->value, array_filter(NominationStatus::cases(), fn ($s) => $s->holdsPlace())));
    }

    private function nominable(User $user)
    {
        $q = StaffRecord::query()->where('status', StaffStatus::Active->value);
        if (TrainingAccess::isManager($user)) {
            return $q;
        }
        $dirs = HrAccess::directorateIds($user);
        $units = HrAccess::unitIds($user);

        return $q->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
            ->where(fn ($w) => $w->whereIn('directorate_id', $dirs ?: [0])->orWhereIn('department_id', $units ?: [0]));
    }

    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'], 'kind' => ['required', 'in:'.implode(',', array_keys(TrainingKind::options()))],
            'provider' => ['nullable', 'string', 'max:200'], 'venue' => ['nullable', 'string', 'max:200'],
            'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'places' => ['nullable', 'integer', 'between:1,500'], 'cost_per_head' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'target' => ['nullable', 'string', 'max:200'], 'objectives' => ['nullable', 'string', 'max:3000'],
            'coordinator_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    private function formData(): array
    {
        return ['kinds' => TrainingKind::options(), 'coordinators' => TrainingAccess::managers()->sortBy('name')];
    }
}
