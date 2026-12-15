<?php

namespace App\Http\Controllers\Planning;

use App\Enums\ActivityStatus;
use App\Http\Controllers\Concerns\DownloadsUnitPapers;
use App\Http\Controllers\Controller;
use App\Models\AnnualPlan;
use App\Models\Attachment;
use App\Models\Directorate;
use App\Models\PlanActivity;
use App\Models\PlanUpdate;
use App\Services\Planning\PlanningService;
use App\Services\Planning\UnitPdf;
use App\Support\Attachments;
use App\Support\HrAccess;
use App\Support\PlanningAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The annual plan: prepared by Planning, approved by the EC, and reported on by each unit every quarter. */
class PlanController extends Controller
{
    use DownloadsUnitPapers;

    public function __construct(private PlanningService $service) {}

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless(PlanningAccess::seesPlan($user), 403);
        $plans = AnnualPlan::withCount('activities')->orderByDesc('year')->get();
        if (! PlanningAccess::isOfficer($user) && ($current = $plans->firstWhere('year', today()->year))) {
            return redirect()->route('planning.plans.show', $current);
        }

        return view('planning.plans.index', ['plans' => $plans, 'officer' => PlanningAccess::isOfficer($user)]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:'.(today()->year - 1), 'max:'.(today()->year + 2), 'unique:annual_plans,year'],
            'title' => ['required', 'string', 'max:255'], 'summary' => ['nullable', 'string', 'max:10000'],
        ], ['year.unique' => 'There is already a plan for that year.']);
        $plan = $this->service->savePlan(null, $data, $request->user());

        return redirect()->route('planning.plans.show', $plan)->with('status', 'Plan started. Add each unit\'s activities.');
    }

    public function show(Request $request, AnnualPlan $plan): View
    {
        $user = $request->user();
        abort_unless(PlanningAccess::seesPlan($user), 403);
        $all = PlanningAccess::seesAll($user);
        $units = HrAccess::directorateIds($user);
        $plan->load(['activities' => fn ($q) => $q->when(! $all, fn ($w) => $w->whereIn('directorate_id', $units ?: [0])), 'activities.directorate', 'activities.updates.user', 'activities.updates.attachments', 'preparer', 'decider']);
        $plan->activities->each->setRelation('plan', $plan);
        $edit = $request->integer('edit') ? $plan->activities->firstWhere('id', $request->integer('edit')) : null;

        return view('planning.plans.show', [
            'plan' => $plan, 'all' => $all, 'officer' => PlanningAccess::isOfficer($user), 'user' => $user, 'edit' => $edit,
            'units' => Directorate::orderBy('name')->get()->mapWithKeys(fn ($d) => [$d->id => $d->name.($d->abbreviation ? ' ('.$d->abbreviation.')' : '')])->all(),
            'statuses' => ActivityStatus::options(), 'quarter' => max(1, min(4, $plan->currentQuarter())),
        ]);
    }

    public function update(Request $request, AnnualPlan $plan): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['title' => ['required', 'string', 'max:255'], 'summary' => ['nullable', 'string', 'max:10000']]);
        $this->service->savePlan($plan, $data, $request->user());

        return back()->with('status', 'Saved.');
    }

    public function submit(Request $request, AnnualPlan $plan): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $this->service->submitPlan($plan, $request->user());

        return back()->with('status', 'Sent to the Executive Chairman for approval.');
    }

    public function decide(Request $request, AnnualPlan $plan): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'decision_note' => ['nullable', 'string', 'max:5000']]);
        $this->service->decidePlan($plan, $data['decision'] === 'approve', $data['decision_note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'approve' ? 'Plan approved.' : 'Plan returned to Planning.');
    }

    public function pdf(Request $request, AnnualPlan $plan, UnitPdf $pdf): Response
    {
        abort_unless(PlanningAccess::seesAll($request->user()), 403);

        return $pdf->plan($plan);
    }

    public function storeActivity(Request $request, AnnualPlan $plan): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $this->service->saveActivity($plan, null, $this->activityData($request), $request->user());

        return back()->with('status', 'Activity added.');
    }

    public function updateActivity(Request $request, PlanActivity $activity): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $this->service->saveActivity($activity->plan, $activity, $this->activityData($request), $request->user());

        return redirect()->route('planning.plans.show', $activity->annual_plan_id)->with('status', 'Activity saved.');
    }

    public function destroyActivity(Request $request, PlanActivity $activity): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $this->service->removeActivity($activity, $request->user());

        return back()->with('status', 'Activity removed.');
    }

    public function progress(Request $request, PlanActivity $activity): RedirectResponse
    {
        abort_unless(PlanningAccess::seesPlan($request->user()), 403);
        $data = $request->validate([
            'quarter' => ['required', 'integer', 'between:1,4'], 'status' => ['required', Rule::enum(ActivityStatus::class), Rule::notIn([ActivityStatus::NotStarted->value])],
            'progress' => ['required', 'integer', 'between:0,100'], 'note' => ['required', 'string', 'max:5000'],
        ] + Attachments::rules(), ['status.not_in' => 'Choose where the activity stands now.'] + Attachments::messages());
        $this->service->postUpdate($activity, $data, $request->file('attachments'), $request->user());

        return back()->with('status', 'Progress reported.');
    }

    public function attachment(Request $request, PlanUpdate $update, Attachment $attachment): Response
    {
        $user = $request->user();
        abort_unless(PlanningAccess::seesAll($user) || in_array((int) $update->activity->directorate_id, HrAccess::directorateIds($user), true), 403);

        return $this->download($request, $update, $attachment, 'planning');
    }

    private function activityData(Request $request): array
    {
        return $request->validate([
            'directorate_id' => ['required', 'integer', 'exists:directorates,id'], 'objective' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'], 'indicator' => ['nullable', 'string', 'max:255'], 'target' => ['nullable', 'string', 'max:255'],
            'starts_quarter' => ['required', 'integer', 'between:1,4'], 'ends_quarter' => ['required', 'integer', 'between:1,4'],
            'budget' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
        ]);
    }
}
