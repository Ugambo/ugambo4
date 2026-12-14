<?php

namespace App\Http\Controllers\Hr;

use App\Enums\AppraisalStatus;
use App\Enums\Promotability;
use App\Http\Controllers\Controller;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\Directorate;
use App\Models\User;
use App\Services\Hr\AppraisalPdf;
use App\Services\Hr\AppraisalService;
use App\Support\AppraisalAccess;
use App\Support\HrAccess;
use App\Support\UserOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The year's appraisal: the officer's own form, the forms waiting for a reporting or countersigning officer, and HR's view of the year. */
class AppraisalController extends Controller
{
    public function __construct(private AppraisalService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $latest = AppraisalCycle::orderByDesc('year')->first();
        $year = $request->integer('year') ?: (int) ($latest?->year ?? today()->year);
        abort_unless($year >= 2000 && $year <= 2100, 404);
        $cycle = AppraisalCycle::where('year', $year)->first();
        $manager = AppraisalAccess::isManager($user);
        $overview = AppraisalAccess::seesAll($user) || HrAccess::headsAny($user);

        $list = collect();
        $counts = collect();
        if ($cycle && $overview) {
            $base = AppraisalAccess::scope($cycle->appraisals()->getQuery(), $user)->where('user_id', '!=', $user->id);
            $counts = (clone $base)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $status = (string) $request->query('status');
            $today = today()->toDateString();
            $list = (clone $base)->with('staff', 'directorate', 'reportingOfficer', 'countersigningOfficer', 'cycle')
                ->when($status === 'late', fn ($q) => $q->where(fn ($l) => $l
                    ->whereIn('status', array_merge($cycle->self_due_on?->lt(today()) ? [AppraisalStatus::SelfAssessment->value] : [],
                        $cycle->review_due_on?->lt(today()) ? [AppraisalStatus::Reporting->value, AppraisalStatus::Countersigning->value] : []))
                    ->orWhere(fn ($x) => $x->where('status', AppraisalStatus::Acknowledging->value)->whereDate('acknowledge_due_on', '<', $today))))
                ->when($status === 'missing', fn ($q) => $q->whereIn('status', AppraisalStatus::openValues())->whereNull('reporting_officer_id'))
                ->when($status !== '' && ! in_array($status, ['late', 'missing'], true), fn ($q) => $q->where('status', $status))
                ->when($request->query('directorate'), fn ($q, $d) => $q->where('directorate_id', $d))
                ->when($request->query('q'), fn ($q, $t) => $q->whereHas('staff', fn ($s) => $s->search($t)))
                ->orderBy('id')->paginate(50)->withQueryString();
        }

        return view('hr.appraisals.index', [
            'year' => $year, 'cycle' => $cycle?->load('events.user'), 'manager' => $manager, 'overview' => $overview, 'list' => $list, 'counts' => $counts,
            'mine' => $cycle ? $cycle->appraisals()->where('user_id', $user->id)->with('reportingOfficer', 'countersigningOfficer')->first() : null,
            'myPast' => Appraisal::where('user_id', $user->id)->with('cycle')->where('status', AppraisalStatus::Completed->value)->latest('id')->get(),
            'waiting' => Appraisal::with('staff', 'cycle')->where(fn ($q) => $q
                ->where(fn ($r) => $r->where('status', AppraisalStatus::Reporting->value)->where('reporting_officer_id', $user->id))
                ->orWhere(fn ($c) => $c->where('status', AppraisalStatus::Countersigning->value)->where('countersigning_officer_id', $user->id))
                ->when($manager, fn ($m) => $m->orWhere(fn ($d) => $d->where('status', AppraisalStatus::Disputed->value)->where('user_id', '!=', $user->id))))->get(),
            'years' => AppraisalCycle::orderByDesc('year')->pluck('year')->push((int) today()->year)->unique()->sortDesc()->values(),
            'directorates' => Directorate::orderBy('name')->get(['id', 'name', 'abbreviation']),
            'missingOfficers' => $cycle && $manager ? $cycle->appraisals()->whereIn('status', AppraisalStatus::openValues())->whereNull('reporting_officer_id')->count() : 0,
        ]);
    }

    public function storeCycle(Request $request): RedirectResponse
    {
        $data = $request->validate($this->cycleRules() + ['year' => ['required', 'integer', 'between:'.(today()->year - 1).','.(today()->year + 1)]]);
        $cycle = $this->service->saveCycle(null, $data, $request->user());

        return redirect()->route('hr.appraisals.index', ['year' => $cycle->year])->with('status', 'The '.$cycle->year.' appraisal is set up. Open it when ready.');
    }

    public function updateCycle(Request $request, AppraisalCycle $cycle): RedirectResponse
    {
        $this->service->saveCycle($cycle, $request->validate($this->cycleRules()), $request->user());

        return back()->with('status', 'Dates saved.');
    }

    public function openCycle(Request $request, AppraisalCycle $cycle): RedirectResponse
    {
        $n = $this->service->open($cycle, $request->user());

        return back()->with('status', 'The '.$cycle->year.' appraisal is open: '.$n.' officers have been told to fill in their self-assessment.');
    }

    public function addMissing(Request $request, AppraisalCycle $cycle): RedirectResponse
    {
        $n = $this->service->addMissing($cycle, $request->user());

        return back()->with('status', $n ? $n.' more officers added.' : 'Every officer in service with a login already has an appraisal.');
    }

    public function closeCycle(Request $request, AppraisalCycle $cycle): RedirectResponse
    {
        $n = $this->service->close($cycle, $request->user());

        return back()->with('status', 'The '.$cycle->year.' appraisal is closed.'.($n ? ' '.$n.' were not completed.' : ''));
    }

    public function show(Request $request, Appraisal $appraisal): View
    {
        $user = $request->user();
        abort_unless(AppraisalAccess::canSee($user, $appraisal), 403);
        $appraisal->load('cycle', 'staff.directorate', 'staff.department', 'reportingOfficer', 'countersigningOfficer', 'completer', 'events.user');
        $officer = $appraisal->user_id === $user->id;

        return view('hr.appraisals.show', [
            'a' => $appraisal, 'officer' => $officer, 'factors' => Appraisal::factors(),
            'seesAssessment' => AppraisalAccess::seesAssessment($user, $appraisal),
            'events' => $officer ? $appraisal->events->reject->internal->values() : $appraisal->events,
            'can' => [
                'fill' => AppraisalAccess::canFill($user, $appraisal), 'report' => AppraisalAccess::canReport($user, $appraisal),
                'countersign' => AppraisalAccess::canCountersign($user, $appraisal), 'acknowledge' => AppraisalAccess::canAcknowledge($user, $appraisal),
                'settle' => AppraisalAccess::canSettle($user, $appraisal), 'reassign' => AppraisalAccess::canReassign($user, $appraisal),
                'cancel' => AppraisalAccess::canCancel($user, $appraisal),
            ],
            'appraisers' => AppraisalAccess::canReassign($user, $appraisal)
                ? UserOptions::from(User::active()->with('directorate', 'paTo')->whereKeyNot($appraisal->user_id)->get()->filter(fn ($u) => AppraisalAccess::canAppraise($u))->sortBy('name'))
                : [],
            'promotability' => Promotability::options(),
        ]);
    }

    public function saveSelf(Request $request, Appraisal $appraisal): RedirectResponse
    {
        $data = $request->validate([
            'duties' => ['nullable', 'string', 'max:5000'], 'achievements' => ['nullable', 'string', 'max:5000'],
            'difficulties' => ['nullable', 'string', 'max:3000'], 'training_needs' => ['nullable', 'string', 'max:2000'],
            'action' => ['required', 'in:save,submit'],
        ]);
        $submit = $data['action'] === 'submit';
        $this->service->saveSelf($appraisal, $data, $submit, $request->user());

        return back()->with('status', $submit ? 'Sent to your reporting officer.' : 'Draft saved.');
    }

    public function report(Request $request, Appraisal $appraisal): RedirectResponse
    {
        $data = $request->validate([
            'scores' => ['required', 'array'], 'scores.*' => ['required', 'integer', 'between:1,5'],
            'strengths' => ['nullable', 'string', 'max:3000'], 'improvements' => ['nullable', 'string', 'max:3000'],
            'reporting_comments' => ['required', 'string', 'max:5000'], 'promotability' => ['required', Rule::enum(Promotability::class)],
        ], ['scores.*.required' => 'Score every factor.'], ['reporting_comments' => 'general comments']);
        $this->service->report($appraisal, $data, $request->user());

        return back()->with('status', $appraisal->status === AppraisalStatus::Countersigning ? 'Sent to the countersigning officer.' : 'Shown to the officer to sign as seen.');
    }

    public function returnToOfficer(Request $request, Appraisal $appraisal): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']], ['note.required' => 'Say what the officer should add or change.']);
        $this->service->returnToOfficer($appraisal, $data['note'], $request->user());

        return back()->with('status', 'Returned to the officer.');
    }

    public function countersign(Request $request, Appraisal $appraisal): RedirectResponse
    {
        $data = $request->validate([
            'agrees' => ['required', 'boolean'], 'countersign_score' => ['nullable', 'numeric', 'between:1,5'], 'countersign_comments' => ['nullable', 'string', 'max:3000'],
        ]);
        $this->service->countersign($appraisal, (bool) $data['agrees'], isset($data['countersign_score']) ? (float) $data['countersign_score'] : null, $data['countersign_comments'] ?? null, $request->user());

        return back()->with('status', 'Countersigned. The officer has been asked to sign it as seen.');
    }

    public function acknowledge(Request $request, Appraisal $appraisal): RedirectResponse
    {
        $data = $request->validate(['agrees' => ['required', 'boolean'], 'officer_comments' => ['nullable', 'string', 'max:3000']]);
        $this->service->acknowledge($appraisal, (bool) $data['agrees'], $data['officer_comments'] ?? null, $request->user());

        return back()->with('status', $data['agrees'] ? 'Signed as seen. Your appraisal is completed.' : 'Signed as seen. HR will look into your disagreement.');
    }

    public function settle(Request $request, Appraisal $appraisal): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:3000'], 'score' => ['nullable', 'numeric', 'between:1,5']], ['note.required' => 'Say how the disagreement was settled.']);
        $this->service->settle($appraisal, $data['note'], isset($data['score']) ? (float) $data['score'] : null, $request->user());

        return back()->with('status', 'Appraisal completed.');
    }

    public function reassign(Request $request, Appraisal $appraisal): RedirectResponse
    {
        $data = $request->validate(['reporting_officer_id' => ['required', 'integer'], 'countersigning_officer_id' => ['nullable', 'integer']], [], ['reporting_officer_id' => 'reporting officer']);
        $this->service->reassign($appraisal, (int) $data['reporting_officer_id'], isset($data['countersigning_officer_id']) ? (int) $data['countersigning_officer_id'] : null, $request->user());

        return back()->with('status', 'Officers changed.');
    }

    public function cancel(Request $request, Appraisal $appraisal): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']], ['note.required' => 'Say why (for example on study leave all year).']);
        $this->service->cancel($appraisal, $data['note'], $request->user());

        return back()->with('status', 'Appraisal cancelled.');
    }

    public function pdf(Request $request, Appraisal $appraisal, AppraisalPdf $pdf): Response
    {
        $user = $request->user();
        abort_unless(AppraisalAccess::canSee($user, $appraisal) && AppraisalAccess::seesAssessment($user, $appraisal), 403);
        activity('appraisal')->causedBy($user)->performedOn($appraisal)->event('printed')->withProperties(['ip' => $request->ip()])->log('Printed an appraisal');

        return $pdf->download($appraisal);
    }

    private function cycleRules(): array
    {
        return [
            'self_due_on' => ['required', 'date'], 'review_due_on' => ['required', 'date', 'after_or_equal:self_due_on'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
