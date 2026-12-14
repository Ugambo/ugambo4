<?php

namespace App\Http\Controllers\Hr;

use App\Enums\PromotionCandidateStatus;
use App\Enums\PromotionExerciseStatus;
use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Http\Controllers\Controller;
use App\Models\PromotionCandidate;
use App\Models\PromotionExercise;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Services\Hr\PromotionLetterPdf;
use App\Services\Hr\PromotionService;
use App\Support\AppraisalAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The promotion exercises: HR's list and recommendations, the EC's approval, the records and letters. */
class PromotionController extends Controller
{
    public function __construct(private PromotionService $service) {}

    public function index(Request $request): View
    {
        abort_unless(AppraisalAccess::seesPromotions($request->user()), 403);

        return view('hr.promotions.index', [
            'exercises' => PromotionExercise::withCount([
                'candidates', 'candidates as recommended' => fn ($q) => $q->whereIn('status', [PromotionCandidateStatus::Recommended->value, PromotionCandidateStatus::Approved->value, PromotionCandidateStatus::Promoted->value]),
                'candidates as promoted' => fn ($q) => $q->where('status', PromotionCandidateStatus::Promoted->value),
            ])->orderByDesc('year')->get(),
            'manager' => AppraisalAccess::isManager($request->user()),
            'nextYear' => max((int) PromotionExercise::max('year') + 1, (int) today()->year),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:'.(today()->year - 1).','.(today()->year + 2)], 'effective_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);
        $exercise = $this->service->create((int) $data['year'], $data['effective_on'], $data['notes'] ?? null, $request->user());

        return redirect()->route('hr.promotions.show', $exercise)->with('status', 'Promotion exercise '.$exercise->year.' set up. Find the officers due.');
    }

    public function show(Request $request, PromotionExercise $exercise): View
    {
        $user = $request->user();
        abort_unless(AppraisalAccess::seesPromotions($user), 403);
        $exercise->load('events.user', 'submitter', 'approver', 'implementer');
        $candidates = $exercise->candidates()->with('staff', 'directorate')
            ->when($request->query('show'), fn ($q, $s) => match ($s) {
                'eligible' => $q->where('eligible', true), 'not_eligible' => $q->where('eligible', false), default => $q->where('status', $s),
            })->get()->sortBy(fn ($c) => [-(int) $c->from_grade, $c->staff?->surname])->values();
        $manager = AppraisalAccess::isManager($user);
        $draft = $exercise->status === PromotionExerciseStatus::Draft;

        return view('hr.promotions.show', [
            'exercise' => $exercise, 'candidates' => $candidates, 'manager' => $manager,
            'counts' => $exercise->candidates()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'canEdit' => $manager && $draft, 'canDecide' => $user->isEc() && $exercise->status === PromotionExerciseStatus::Submitted,
            'addable' => $manager && $draft ? StaffRecord::where('status', StaffStatus::Active->value)->whereNotNull('grade_level')->where('grade_level', '<', 17)
                ->whereNotIn('rank', [Rank::ExecutiveChairman->value, Rank::ExecutiveDirector->value])
                ->whereNotIn('id', $exercise->candidates()->pluck('staff_record_id'))->rollOrder()->get()
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->displayName(), 'detail' => trim($s->file_number.' · '.$s->gradeLabel().' · '.$s->designation, ' ·')])->values()->all() : [],
            'examFrom' => (int) Setting::get('promotion_exam_from_grade', 7),
        ]);
    }

    public function update(Request $request, PromotionExercise $exercise): RedirectResponse
    {
        $data = $request->validate(['effective_on' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:3000']]);
        $this->service->update($exercise, $data['effective_on'], $data['notes'] ?? null, $request->user());

        return back()->with('status', 'Saved; eligibility checked again for the new date.');
    }

    public function findDue(Request $request, PromotionExercise $exercise): RedirectResponse
    {
        $n = $this->service->findDue($exercise, $request->user());

        return back()->with('status', $n ? $n.' officers due by years on grade added to the list.' : 'No more officers are due by years on grade.');
    }

    public function refresh(Request $request, PromotionExercise $exercise): RedirectResponse
    {
        $this->service->refresh($exercise, $request->user());

        return back()->with('status', 'Eligibility checked again: appraisals, years on grade and open cases.');
    }

    public function add(Request $request, PromotionExercise $exercise): RedirectResponse
    {
        $data = $request->validate(['staff_record_id' => ['required', 'integer', 'exists:staff_records,id']], [], ['staff_record_id' => 'officer']);
        $c = $this->service->add($exercise, StaffRecord::findOrFail($data['staff_record_id']), $request->user());

        return redirect()->route('hr.promotions.candidates.show', $c)->with('status', $c->staff->displayName().' added to the list.');
    }

    public function submit(Request $request, PromotionExercise $exercise): RedirectResponse
    {
        $this->service->submit($exercise, $request->user());

        return back()->with('status', 'Sent to the Executive Chairman for approval.');
    }

    public function decide(Request $request, PromotionExercise $exercise): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:approve,return'], 'note' => ['nullable', 'required_if:action,return', 'string', 'max:3000'],
            'not_approved' => ['nullable', 'array'], 'not_approved.*' => ['integer'], 'notes' => ['nullable', 'array'], 'notes.*' => ['nullable', 'string', 'max:1000'],
        ], ['note.required_if' => 'Say what HR should look at again.']);
        if ($data['action'] === 'return') {
            $this->service->returnExercise($exercise, $data['note'], $request->user());

            return back()->with('status', 'Returned to HR.');
        }
        $n = $this->service->approve($exercise, array_map('intval', $data['not_approved'] ?? []), array_filter($data['notes'] ?? []), $data['note'] ?? null, $request->user());

        return back()->with('status', $n.' promotions approved. HR will put them on the records.');
    }

    public function implement(Request $request, PromotionExercise $exercise): RedirectResponse
    {
        $n = $this->service->implement($exercise, $request->user());

        return back()->with('status', $n.' promotions put on the records. The officers have been told; their letters are ready.');
    }

    public function candidate(Request $request, PromotionCandidate $candidate): View
    {
        $user = $request->user();
        abort_unless(AppraisalAccess::seesPromotions($user), 403);
        $candidate->load('exercise', 'staff.directorate', 'staff.department', 'events.user');

        return view('hr.promotions.candidate', [
            'c' => $candidate, 'canEdit' => AppraisalAccess::isManager($user) && $candidate->exercise->status === PromotionExerciseStatus::Draft,
            'appraisals' => $candidate->staff?->appraisals()->with('cycle')->where('status', 'completed')->latest('id')->take(4)->get() ?? collect(),
            'ranks' => collect(Rank::cases())->reject(fn ($r) => $r === Rank::ExecutiveChairman)->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all(),
        ]);
    }

    public function recommend(Request $request, PromotionCandidate $candidate): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:recommend,not_recommend,listed'], 'to_grade' => ['required', 'integer', 'between:2,17'],
            'exam_score' => ['nullable', 'numeric', 'between:0,100'], 'to_designation' => ['nullable', 'string', 'max:150'],
            'to_rank' => ['nullable', Rule::enum(Rank::class)], 'hr_note' => ['nullable', 'string', 'max:2000'],
        ], [], ['to_grade' => 'new grade level', 'hr_note' => 'note']);
        $this->service->recommend($candidate, $data, $request->user());
        $next = $candidate->exercise->candidates()->where('status', PromotionCandidateStatus::Listed->value)->where('id', '!=', $candidate->id)->orderBy('id')->first();

        return ($next && $request->boolean('next') ? redirect()->route('hr.promotions.candidates.show', $next) : redirect()->route('hr.promotions.show', $candidate->exercise))
            ->with('status', $candidate->staff?->displayName().': '.mb_strtolower($candidate->status->label()).'.');
    }

    public function remove(Request $request, PromotionCandidate $candidate): RedirectResponse
    {
        $exercise = $candidate->exercise;
        $this->service->remove($candidate, $request->user());

        return redirect()->route('hr.promotions.show', $exercise)->with('status', 'Taken off the list.');
    }

    public function letter(Request $request, PromotionCandidate $candidate, PromotionLetterPdf $pdf): Response
    {
        abort_unless(AppraisalAccess::canSeeLetter($request->user(), $candidate), 403);

        return $pdf->download($candidate);
    }
}
