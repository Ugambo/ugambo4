<?php

namespace App\Http\Controllers\Hr;

use App\Enums\DisciplineCategory;
use App\Enums\DisciplinePenalty;
use App\Enums\DisciplineStatus;
use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\DisciplinaryCase;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\Hr\DisciplinePdf;
use App\Services\Hr\DisciplineService;
use App\Support\Attachments;
use App\Support\DisciplineAccess;
use App\Support\HrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Disciplinary cases: queries, replies, panels, decisions and appeals. Confidential: see DisciplineAccess. */
class DisciplineController extends Controller
{
    /** Papers the officer may see on their own case. */
    private const OFFICER_PAPERS = ['query', 'reply', 'appeal'];

    public function __construct(private DisciplineService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(DisciplineAccess::seesAny($user), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:open,to_me,mine,all,'.implode(',', array_keys(DisciplineStatus::options()))],
        ]);
        $toMe = DisciplineAccess::awaiting(DisciplinaryCase::query(), $user)->count();
        $status = $filters['status'] ?? ($toMe ? 'to_me' : 'open');
        $cases = DisciplineAccess::scope(DisciplinaryCase::query(), $user)
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'to_me', fn ($q) => DisciplineAccess::awaiting($q, $user))
            ->when($status === 'mine', fn ($q) => $q->where('user_id', $user->id))
            ->when(! in_array($status, ['open', 'to_me', 'mine', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('subject', 'like', "%{$t}%")
                ->orWhereHas('staff', fn ($s) => $s->search($t))))
            ->with('staff', 'directorate', 'issuer')->latest('id')->paginate(30)->withQueryString();

        return view('hr.discipline.index', [
            'cases' => $cases, 'filters' => ['status' => $status] + $filters, 'statuses' => DisciplineStatus::options(), 'toMe' => $toMe,
            'issues' => DisciplineAccess::issuesAny($user), 'officer' => DisciplineAccess::isOfficer($user),
            'mine' => DisciplinaryCase::where('user_id', $user->id)->exists(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless(DisciplineAccess::issuesAny($user), 403);
        $staff = $this->queryable($user)->rollOrder()->get(['id', 'title', 'surname', 'first_name', 'other_names', 'file_number', 'designation', 'user_id', 'rank', 'status', 'directorate_id', 'department_id']);

        return view('hr.discipline.create', [
            'staff' => $staff, 'selected' => $request->integer('staff') ?: null, 'categories' => DisciplineCategory::options(),
            'replyDays' => (int) Setting::get('discipline_reply_days', 3),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'staff_record_id' => ['required', 'integer', 'exists:staff_records,id'],
            'category' => ['required', 'in:'.implode(',', array_keys(DisciplineCategory::options()))],
            'subject' => ['required', 'string', 'max:200'], 'allegation' => ['required', 'string', 'max:5000'],
            'reply_days' => ['nullable', 'integer', 'between:1,30'],
        ] + Attachments::rules(), Attachments::messages(), ['staff_record_id' => 'officer']);
        $case = $this->service->issue(StaffRecord::findOrFail($data['staff_record_id']), $data, $request->user(), $request->file('attachments') ?? []);

        return redirect()->route('hr.discipline.show', $case)->with('status', 'Query '.$case->number.' issued. The officer has been told.');
    }

    public function show(Request $request, DisciplinaryCase $case): View
    {
        $user = $request->user();
        abort_unless(DisciplineAccess::canSee($user, $case), 403);
        $case->load('staff.directorate', 'staff.department', 'officer', 'issuer', 'considerer', 'chair', 'panel', 'decider', 'appealDecider', 'events.user', 'attachments');
        $whole = DisciplineAccess::seesWhole($user, $case);
        activity('discipline')->causedBy($user)->performedOn($case)->event('viewed')->withProperties(['number' => $case->number, 'ip' => $request->ip()])->log('Opened case '.$case->number);

        return view('hr.discipline.show', [
            'case' => $case, 'whole' => $whole, 'subject' => DisciplineAccess::isSubject($user, $case),
            'events' => $whole ? $case->events : $case->events->where('internal', false)->values(),
            'papers' => $whole ? $case->attachments : $case->attachments->whereIn('category', self::OFFICER_PAPERS)->values(),
            'can' => [
                'reply' => DisciplineAccess::canReply($user, $case), 'consider' => DisciplineAccess::canConsider($user, $case),
                'panel' => DisciplineAccess::canSetPanel($user, $case), 'report' => DisciplineAccess::canReportPanel($user, $case),
                'decide' => DisciplineAccess::canDecide($user, $case), 'appeal' => DisciplineAccess::canAppeal($user, $case),
                'appealDecision' => DisciplineAccess::canDecideAppeal($user, $case), 'withdraw' => DisciplineAccess::canWithdraw($user, $case),
                'comment' => $case->status->isOpen(),
            ],
            'penalties' => DisciplinePenalty::options(),
            'minorOnly' => ! $user->isEc(),
            'people' => $whole && DisciplineAccess::canSetPanel($user, $case)
                ? User::active()->where('id', '!=', (int) $case->user_id)->where('rank', '!=', Rank::ExecutiveChairman->value)->orderBy('name')->get(['id', 'name', 'designation'])
                : collect(),
            'staffStatus' => $case->staff?->status === StaffStatus::Active ? null : $case->staff?->status?->label(),
            'hcmHead' => HrAccess::head(),
        ]);
    }

    public function reply(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $data = $request->validate(['reply' => ['required', 'string', 'max:10000']] + Attachments::rules(), Attachments::messages());
        $this->service->reply($case, $data['reply'], $request->user(), $request->file('attachments') ?? []);

        return back()->with('status', 'Reply recorded.');
    }

    public function consider(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'in:close,decide,panel'], 'note' => ['required', 'string', 'max:3000'],
            'penalty' => ['nullable', 'required_if:outcome,decide', 'in:'.implode(',', array_keys(DisciplinePenalty::options()))],
        ], ['penalty.required_if' => 'Choose the penalty proposed.']);
        $this->service->consider($case, $data['outcome'], $data['note'], $data['penalty'] ?? null, $request->user());

        return back()->with('status', ['close' => 'Case closed with no further action.', 'decide' => 'Sent for a decision.', 'panel' => 'Referred to a disciplinary panel.'][$data['outcome']]);
    }

    public function panel(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $data = $request->validate([
            'chair_id' => ['required', 'integer', 'exists:users,id'], 'members' => ['nullable', 'array', 'max:8'], 'members.*' => ['integer', 'exists:users,id'],
            'hearing_on' => ['required', 'date', 'after_or_equal:today'], 'hearing_time' => ['nullable', 'date_format:H:i'], 'hearing_venue' => ['required', 'string', 'max:200'],
        ], [], ['chair_id' => 'chair', 'hearing_on' => 'hearing date']);
        $this->service->setPanel($case, (int) $data['chair_id'], $data['members'] ?? [], $data['hearing_on'], $data['hearing_time'] ?? null, $data['hearing_venue'], $request->user());

        return back()->with('status', 'Panel set. The members and the officer have been told.');
    }

    public function panelReport(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $data = $request->validate([
            'report' => ['required', 'string', 'max:10000'], 'penalty' => ['required', 'in:'.implode(',', array_keys(DisciplinePenalty::options()))],
        ] + Attachments::rules(), Attachments::messages());
        $this->service->panelReport($case, $data['report'], $data['penalty'], $request->user(), $request->file('attachments') ?? []);

        return back()->with('status', 'Panel report sent for a decision.');
    }

    public function decide(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $data = $request->validate(['penalty' => ['required', 'in:'.implode(',', array_keys(DisciplinePenalty::options()))], 'decision' => ['required', 'string', 'max:5000']]);
        $this->service->decide($case, $data['penalty'], $data['decision'], $request->user());

        return back()->with('status', $case->refresh()->status === DisciplineStatus::Decision
            ? 'That penalty is for the Executive Chairman: the case has gone to the EC with your recommendation.' : 'Decision recorded. The officer has been told.');
    }

    public function appeal(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $data = $request->validate(['appeal' => ['required', 'string', 'max:10000']] + Attachments::rules(), Attachments::messages());
        $this->service->appeal($case, $data['appeal'], $request->user(), $request->file('attachments') ?? []);

        return back()->with('status', 'Appeal sent to the Executive Chairman.');
    }

    public function appealDecision(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'in:'.implode(',', array_keys(DisciplinaryCase::APPEAL_OUTCOMES))], 'note' => ['required', 'string', 'max:5000'],
            'penalty' => ['nullable', 'required_if:outcome,varied', 'in:'.implode(',', array_keys(DisciplinePenalty::options()))],
        ], ['penalty.required_if' => 'Choose the new penalty.']);
        $this->service->decideAppeal($case, $data['outcome'], $data['penalty'] ?? null, $data['note'], $request->user());

        return back()->with('status', 'Appeal decided. The case is closed.');
    }

    public function withdraw(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $this->service->withdraw($case, $data['note'], $request->user());

        return back()->with('status', 'Query withdrawn.');
    }

    public function comment(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->comment($case, $data['body'], $request->user(), $request->file('attachments') ?? []);

        return back()->with('status', 'Written on the case.');
    }

    public function letter(Request $request, DisciplinaryCase $case, string $kind, DisciplinePdf $pdf): Response
    {
        $user = $request->user();
        abort_unless(DisciplineAccess::canSee($user, $case), 403);
        abort_unless(match ($kind) {
            'query' => true, 'decision' => (bool) $case->penalty, 'appeal' => (bool) $case->appeal_outcome, default => false,
        }, 404);
        activity('discipline')->causedBy($user)->performedOn($case)->event('download')->withProperties(['number' => $case->number, 'ip' => $request->ip()])
            ->log('Printed the '.$kind.' letter on '.$case->number);

        return $pdf->download($case, $kind);
    }

    public function attachment(Request $request, DisciplinaryCase $case, Attachment $attachment): Response
    {
        $user = $request->user();
        abort_unless(DisciplineAccess::canSee($user, $case), 403);
        abort_unless($attachment->attachable_type === $case->getMorphClass() && (int) $attachment->attachable_id === $case->id, 404);
        abort_unless(DisciplineAccess::seesWhole($user, $case) || in_array($attachment->category, self::OFFICER_PAPERS, true), 403);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('discipline')->causedBy($user)->performedOn($case)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a paper from '.$case->number);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Officers in service whom $user may query. */
    private function queryable(User $user)
    {
        $q = StaffRecord::query()->where('status', StaffStatus::Active->value)->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
            ->where(fn ($w) => $w->whereNull('rank')->orWhere('rank', '!=', Rank::ExecutiveChairman->value));
        if (DisciplineAccess::isOfficer($user)) {
            return $q;
        }
        $dirs = HrAccess::directorateIds($user);
        $units = HrAccess::unitIds($user);

        return $q->where(fn ($w) => $w->whereIn('directorate_id', $dirs ?: [0])->orWhereIn('department_id', $units ?: [0]));
    }
}
