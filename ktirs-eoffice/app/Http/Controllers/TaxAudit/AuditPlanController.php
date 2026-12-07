<?php

namespace App\Http\Controllers\TaxAudit;

use App\Http\Controllers\Controller;
use App\Models\AuditPlan;
use App\Services\TaxAudit\AuditService;
use App\Support\TaxAuditAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The yearly audit plans: the taxpayers selected and why, approved by the Director. */
class AuditPlanController extends Controller
{
    public function __construct(private AuditService $audits) {}

    public function index(Request $request): View
    {
        abort_unless(TaxAuditAccess::seesAll($request->user()), 403);

        return view('tax-audit.plans.index', [
            'plans' => AuditPlan::with('preparer', 'approver')->withCount('cases')->orderByDesc('year')->latest('id')->get(),
            'canCreate' => TaxAuditAccess::isAuditor($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', 'min:2000', 'max:2100'], 'title' => ['required', 'string', 'max:150'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $plan = $this->audits->createPlan($data, $request->user());

        return redirect()->route('tax-audit.plans.show', $plan)->with('status', 'Plan started. Add the taxpayers to audit.');
    }

    public function show(Request $request, AuditPlan $plan): View
    {
        $user = $request->user();
        abort_unless(TaxAuditAccess::seesAll($user), 403);
        $plan->load('preparer', 'approver');

        return view('tax-audit.plans.show', [
            'plan' => $plan,
            'cases' => $plan->cases()->withTotals()->with('lead', 'office')->get(),
            'canEdit' => $plan->isEditable() && TaxAuditAccess::isAuditor($user),
            'isManager' => TaxAuditAccess::isManager($user),
        ]);
    }

    public function update(Request $request, AuditPlan $plan): RedirectResponse
    {
        abort_unless($plan->isEditable() && TaxAuditAccess::isAuditor($request->user()), 403);
        $plan->update($request->validate(['title' => ['required', 'string', 'max:150'], 'notes' => ['nullable', 'string', 'max:2000']]));

        return back()->with('status', 'Plan saved.');
    }

    public function submit(Request $request, AuditPlan $plan): RedirectResponse
    {
        $this->audits->submitPlan($plan, $request->user());

        return back()->with('status', 'Plan sent to the Director for approval.');
    }

    public function decide(Request $request, AuditPlan $plan): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->audits->decidePlan($plan, $request->user(), $data['decision'] === 'approve', $data['note'] ?? null);

        return back()->with('status', $data['decision'] === 'approve' ? 'Plan approved.' : 'Plan returned for changes.');
    }
}
