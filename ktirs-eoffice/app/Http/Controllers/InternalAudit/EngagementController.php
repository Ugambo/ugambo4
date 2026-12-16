<?php

namespace App\Http\Controllers\InternalAudit;

use App\Enums\EngagementKind;
use App\Enums\EngagementStatus;
use App\Enums\ProgrammeStatus;
use App\Models\Attachment;
use App\Models\AuditEngagement;
use App\Models\AuditProgramme;
use App\Models\AuditRisk;
use App\Models\Directorate;
use App\Services\InternalAudit\InternalAuditPdf;
use App\Services\InternalAudit\ProgrammeService;
use App\Support\Attachments;
use App\Support\InternalAuditAccess;
use App\Support\WorkingPaperAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Internal audits of departments: planned, in fieldwork, reported with findings, closed. */
class EngagementController extends Base
{
    public function __construct(private ProgrammeService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(InternalAuditAccess::seesMenu($user), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'string', 'in:open,mine,late,all,'.implode(',', array_keys(EngagementStatus::options()))],
            'directorate_id' => ['nullable', 'integer'], 'year' => ['nullable', 'integer'],
        ]);
        $auditor = InternalAuditAccess::isAuditor($user);
        $status = $filters['status'] ?? 'open';
        $engagements = InternalAuditAccess::scopeEngagements(AuditEngagement::query(), $user)->with('directorate', 'lead', 'programme')
            ->withCount(['findings', 'findings as open_findings_count' => fn ($q) => $q->open()])
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'mine', fn ($q) => $q->open()->where(fn ($w) => $w->where('lead_id', $user->id)->orWhereJsonContains('team_ids', $user->id)))
            ->when($status === 'late', fn ($q) => $q->where(fn ($w) => $w->where(fn ($x) => $x->where('status', EngagementStatus::Planned->value)->where('starts_on', '<', today()->toDateString()))
                ->orWhere(fn ($x) => $x->where('status', EngagementStatus::Fieldwork->value)->where('ends_on', '<', today()->toDateString()))))
            ->when(! in_array($status, ['open', 'mine', 'late', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['directorate_id'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->when($filters['year'] ?? null, fn ($q, $y) => $q->whereHas('programme', fn ($p) => $p->where('year', $y)))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")))
            ->orderByRaw('case status when ? then 0 when ? then 1 when ? then 2 else 3 end', ['fieldwork', 'planned', 'reported'])
            ->orderByRaw('starts_on is null')->orderBy('starts_on')->latest('id')->paginate(25)->withQueryString();

        return view('internal-audit.engagements.index', [
            'engagements' => $engagements, 'filters' => ['status' => $status] + $filters, 'auditor' => $auditor,
            'manager' => InternalAuditAccess::isManager($user), 'statuses' => EngagementStatus::options(),
            'units' => $auditor || InternalAuditAccess::seesAll($user) ? Directorate::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(InternalAuditAccess::isManager($request->user()), 403);

        return view('internal-audit.engagements.form', $this->formData(new AuditEngagement([
            'audit_programme_id' => $request->integer('programme') ?: null, 'kind' => EngagementKind::Regular,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $engagement = $this->service->saveEngagement(null, $this->validated($request), $request->user());

        return redirect()->route('internal-audit.engagements.show', $engagement)->with('status', 'Audit '.$engagement->number.' planned.');
    }

    public function edit(Request $request, AuditEngagement $engagement): View
    {
        abort_unless(InternalAuditAccess::isManager($request->user()) && $engagement->status === EngagementStatus::Planned, 403);

        return view('internal-audit.engagements.form', $this->formData($engagement));
    }

    public function update(Request $request, AuditEngagement $engagement): RedirectResponse
    {
        $this->service->saveEngagement($engagement, $this->validated($request), $request->user());

        return redirect()->route('internal-audit.engagements.show', $engagement)->with('status', 'Plan saved.');
    }

    public function show(Request $request, AuditEngagement $engagement): View
    {
        $user = $request->user();
        abort_unless(InternalAuditAccess::canSeeEngagement($user, $engagement), 403);
        $engagement->load('directorate.head', 'lead', 'programme', 'queries.addressee', 'findings.owner', 'events.user', 'attachments', 'risks', 'papers.preparer', 'papers.attachments');
        $auditor = InternalAuditAccess::isAuditor($user);
        $leads = $engagement->lead_id === $user->id || InternalAuditAccess::isManager($user);

        return view('internal-audit.engagements.show', [
            'engagement' => $engagement, 'auditor' => $auditor, 'manager' => InternalAuditAccess::isManager($user),
            'leads' => $leads, 'team' => $engagement->team(),
            'riskOptions' => $leads ? AuditRisk::open()->with('directorate')->get()
                ->sortBy(fn ($r) => [$r->directorate_id === $engagement->directorate_id ? 0 : 1, -$r->score])
                ->map(fn ($r) => ['id' => $r->id, 'name' => $r->number.' · '.$r->title, 'detail' => ($r->directorate?->name ?? '—').' · '.$r->level()->label().' ('.$r->score.')'])->values()->all() : [],
            'papers' => $auditor ? $engagement->papers : collect(),
            'canPaper' => WorkingPaperAccess::canWrite($user, $engagement),
        ]);
    }

    public function start(Request $request, AuditEngagement $engagement): RedirectResponse
    {
        $this->service->start($engagement, $request->user());

        return back()->with('status', 'Fieldwork started. The head of the department has been told.');
    }

    public function report(Request $request, AuditEngagement $engagement): RedirectResponse
    {
        $data = $request->validate(['report_summary' => ['required', 'string', 'max:10000']] + Attachments::rules(), Attachments::messages());
        $this->service->report($engagement, $data['report_summary'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Report issued. The head of the department, the ED and the Executive Chairman have been told.');
    }

    public function close(Request $request, AuditEngagement $engagement): RedirectResponse
    {
        $data = $request->validate(['closing_note' => ['nullable', 'string', 'max:2000']]);
        $this->service->close($engagement, $data['closing_note'] ?? null, $request->user());

        return back()->with('status', 'Audit closed.');
    }

    public function cancel(Request $request, AuditEngagement $engagement): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->cancel($engagement, $data['reason'], $request->user());

        return back()->with('status', 'Audit cancelled.');
    }

    public function pdf(Request $request, AuditEngagement $engagement, InternalAuditPdf $pdf): Response
    {
        abort_unless(InternalAuditAccess::canSeeEngagement($request->user(), $engagement) && $engagement->reported_at, 403);

        return $pdf->report($engagement);
    }

    public function attachment(Request $request, AuditEngagement $engagement, Attachment $attachment): Response
    {
        abort_unless(InternalAuditAccess::canSeeEngagement($request->user(), $engagement), 403);

        return $this->download($request, $engagement, $attachment);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'audit_programme_id' => ['nullable', 'integer', 'exists:internal_audit_programmes,id'],
            'kind' => ['required', Rule::enum(EngagementKind::class)], 'title' => ['required', 'string', 'max:255'],
            'directorate_id' => ['required', 'integer', 'exists:directorates,id'], 'quarter' => ['nullable', 'integer', 'between:1,4'],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'objectives' => ['required', 'string', 'max:5000'], 'lead_id' => ['nullable', 'integer'], 'team_ids' => ['nullable', 'array'], 'team_ids.*' => ['integer'],
        ]);
    }

    private function formData(AuditEngagement $engagement): array
    {
        return [
            'engagement' => $engagement, 'kinds' => EngagementKind::options(), 'units' => Directorate::orderBy('name')->get(['id', 'name']),
            'programmes' => AuditProgramme::orderByDesc('year')->get(), 'team' => InternalAuditAccess::team(),
            'approvedNote' => $engagement->programme?->status === ProgrammeStatus::Approved,
        ];
    }
}
