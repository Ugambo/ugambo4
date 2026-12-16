<?php

namespace App\Http\Controllers\InternalAudit;

use App\Enums\RiskCategory;
use App\Enums\RiskLevel;
use App\Enums\RiskStatus;
use App\Models\AuditEngagement;
use App\Models\AuditRisk;
use App\Models\Directorate;
use App\Models\User;
use App\Services\InternalAudit\RiskService;
use App\Support\InternalAuditAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Internal Audit's risk register: the heat map, each risk with its reviews and the department's updates. */
class RiskController extends Base
{
    public function __construct(private RiskService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(InternalAuditAccess::seesMenu($user), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:open,review,closed,all'],
            'level' => ['nullable', Rule::enum(RiskLevel::class)], 'category' => ['nullable', Rule::enum(RiskCategory::class)],
            'directorate_id' => ['nullable', 'integer'], 'cell' => ['nullable', 'regex:/^[1-5]-[1-5]$/'],
        ]);
        $status = $filters['status'] ?? 'open';
        $base = InternalAuditAccess::scopeRisks(AuditRisk::query(), $user)
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['directorate_id'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")));
        // The heat map counts the open risks in view, whatever level or cell is picked.
        $map = (clone $base)->open()->selectRaw('likelihood, impact, count(*) as n')->groupBy('likelihood', 'impact')->get()
            ->mapWithKeys(fn ($r) => [$r->likelihood.'-'.$r->impact => (int) $r->n])->all();
        $risks = $base->with('directorate', 'owner')->withCount('findings')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'review', fn ($q) => $q->reviewDue())
            ->when($status === 'closed', fn ($q) => $q->where('status', RiskStatus::Closed->value))
            ->when($filters['level'] ?? null, fn ($q, $l) => $q->level(RiskLevel::from($l)))
            ->when($filters['cell'] ?? null, function ($q, $cell) {
                [$l, $i] = array_map('intval', explode('-', $cell));
                $q->where('likelihood', $l)->where('impact', $i);
            })
            ->orderByDesc('score')->orderBy('review_on')->paginate(25)->withQueryString();
        $all = InternalAuditAccess::seesAll($user);

        return view('internal-audit.risks.index', [
            'risks' => $risks, 'map' => $map, 'filters' => ['status' => $status] + $filters, 'auditor' => InternalAuditAccess::isAuditor($user),
            'levels' => RiskLevel::options(), 'categories' => RiskCategory::options(),
            'units' => $all ? Directorate::orderBy('name')->get(['id', 'name']) : Directorate::whereIn('id', InternalAuditAccess::unitIds($user))->orderBy('name')->get(['id', 'name']),
            'dueCount' => InternalAuditAccess::scopeRisks(AuditRisk::query(), $user)->reviewDue()->count(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(InternalAuditAccess::isAuditor($request->user()), 403);

        return view('internal-audit.risks.form', $this->formData(new AuditRisk([
            'directorate_id' => $request->integer('unit') ?: null, 'likelihood' => 3, 'impact' => 3,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $risk = $this->service->save(null, $this->validated($request), $request->user());

        return redirect()->route('internal-audit.risks.show', $risk)->with('status', 'Risk '.$risk->number.' recorded. Its owner has been told.');
    }

    public function edit(Request $request, AuditRisk $risk): View
    {
        abort_unless(InternalAuditAccess::isAuditor($request->user()) && $risk->status !== RiskStatus::Closed, 403);

        return view('internal-audit.risks.form', $this->formData($risk));
    }

    public function update(Request $request, AuditRisk $risk): RedirectResponse
    {
        $this->service->save($risk, $this->validated($request), $request->user());

        return redirect()->route('internal-audit.risks.show', $risk)->with('status', 'Risk saved.');
    }

    public function show(Request $request, AuditRisk $risk): View
    {
        $user = $request->user();
        abort_unless(InternalAuditAccess::canSeeRisk($user, $risk), 403);
        $risk->load('directorate.head', 'owner', 'creator', 'events.user', 'findings.directorate', 'engagements');
        $auditor = InternalAuditAccess::isAuditor($user);

        return view('internal-audit.risks.show', [
            'risk' => $risk, 'auditor' => $auditor, 'manager' => InternalAuditAccess::isManager($user),
            'canUpdate' => InternalAuditAccess::canUpdateRisk($user, $risk),
            'engagements' => $risk->engagements->filter(fn ($e) => InternalAuditAccess::canSeeEngagement($user, $e)),
            'findings' => $risk->findings->filter(fn ($f) => InternalAuditAccess::canSeeFinding($user, $f)),
            'ratings' => AuditRisk::CONTROL_RATINGS,
        ]);
    }

    public function review(Request $request, AuditRisk $risk): RedirectResponse
    {
        $data = $request->validate([
            'likelihood' => ['required', 'integer', 'between:1,5'], 'impact' => ['required', 'integer', 'between:1,5'],
            'residual_likelihood' => ['nullable', 'integer', 'between:1,5'], 'residual_impact' => ['nullable', 'integer', 'between:1,5'],
            'control_rating' => ['nullable', Rule::in(array_keys(AuditRisk::CONTROL_RATINGS))], 'note' => ['required', 'string', 'max:5000'],
        ]);
        $this->service->review($risk, $data, $request->user());

        return back()->with('status', 'Review recorded. Next review by '.$risk->fresh()->review_on->format('j M Y').'.');
    }

    public function progress(Request $request, AuditRisk $risk): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $this->service->progress($risk, $data['body'], $request->user());

        return back()->with('status', 'Update sent to Internal Audit.');
    }

    public function close(Request $request, AuditRisk $risk): RedirectResponse
    {
        $data = $request->validate(['closing_note' => ['required', 'string', 'max:2000']]);
        $this->service->close($risk, $data['closing_note'], $request->user());

        return back()->with('status', 'Risk closed.');
    }

    public function reopen(Request $request, AuditRisk $risk): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $this->service->reopen($risk, $data['note'], $request->user());

        return back()->with('status', 'Risk reopened. Review it now.');
    }

    /** The risks an audit covers, chosen on the audit's page. */
    public function link(Request $request, AuditEngagement $engagement): RedirectResponse
    {
        $data = $request->validate(['risk_ids' => ['nullable', 'array'], 'risk_ids.*' => ['integer']]);
        $this->service->linkToEngagement($engagement, $data['risk_ids'] ?? [], $request->user());

        return back()->with('status', 'Risks covered by this audit saved.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'], 'description' => ['required', 'string', 'max:5000'],
            'category' => ['required', Rule::enum(RiskCategory::class)], 'directorate_id' => ['required', 'integer', 'exists:directorates,id'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'likelihood' => ['required', 'integer', 'between:1,5'], 'impact' => ['required', 'integer', 'between:1,5'],
            'controls' => ['nullable', 'string', 'max:5000'], 'control_rating' => ['nullable', Rule::in(array_keys(AuditRisk::CONTROL_RATINGS))],
            'mitigation' => ['nullable', 'string', 'max:5000'], 'target_on' => ['nullable', 'date'],
            'residual_likelihood' => ['nullable', 'integer', 'between:1,5'], 'residual_impact' => ['nullable', 'integer', 'between:1,5'],
        ]);
    }

    private function formData(AuditRisk $risk): array
    {
        return [
            'risk' => $risk, 'categories' => RiskCategory::options(), 'units' => Directorate::with('head')->orderBy('name')->get(),
            'ratings' => AuditRisk::CONTROL_RATINGS,
            'officers' => User::active()->with('directorate')->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'detail' => trim(($u->designation ?? '').' · '.($u->directorate?->name ?? ''), ' ·'),
            ])->all(),
        ];
    }
}
