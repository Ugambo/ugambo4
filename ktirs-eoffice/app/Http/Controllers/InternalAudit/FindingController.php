<?php

namespace App\Http\Controllers\InternalAudit;

use App\Enums\FindingRisk;
use App\Enums\FindingStatus;
use App\Models\Attachment;
use App\Models\AuditEngagement;
use App\Models\AuditQuery;
use App\Models\AuditRisk;
use App\Models\Directorate;
use App\Models\InternalAuditFinding;
use App\Models\Setting;
use App\Models\User;
use App\Services\InternalAudit\FindingService;
use App\Support\Attachments;
use App\Support\InternalAuditAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Audit findings and the follow-up of the actions agreed on them. */
class FindingController extends Base
{
    public function __construct(private FindingService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(InternalAuditAccess::seesMenu($user), 403);
        $auditor = InternalAuditAccess::isAuditor($user);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'directorate_id' => ['nullable', 'integer'], 'risk' => ['nullable', Rule::enum(FindingRisk::class)],
            'status' => ['nullable', 'string', 'in:open,overdue,to_verify,mine,all,'.implode(',', array_keys(FindingStatus::options()))],
        ]);
        $status = $filters['status'] ?? ($auditor ? 'open' : 'mine');
        $findings = InternalAuditAccess::scopeFindings(InternalAuditFinding::query(), $user)->with('directorate', 'owner', 'engagement')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status === 'to_verify', fn ($q) => $q->where('status', FindingStatus::Implemented->value))
            ->when($status === 'mine', fn ($q) => $q->open()->where(fn ($w) => $w->where('owner_id', $user->id)->orWhereIn('directorate_id', InternalAuditAccess::headedIds($user) ?: [0])))
            ->when(! in_array($status, ['open', 'overdue', 'to_verify', 'mine', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['risk'] ?? null, fn ($q, $r) => $q->where('risk', $r))
            ->when($filters['directorate_id'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")))
            ->orderByRaw('case risk when ? then 0 when ? then 1 else 2 end', ['high', 'medium'])
            ->orderByRaw('coalesce(target_on, response_due_on)')->latest('id')->paginate(25)->withQueryString();

        return view('internal-audit.findings.index', [
            'findings' => $findings, 'filters' => ['status' => $status] + $filters, 'auditor' => $auditor,
            'statuses' => FindingStatus::options(), 'risks' => FindingRisk::options(),
            'units' => InternalAuditAccess::seesAll($user) ? Directorate::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(InternalAuditAccess::isAuditor($request->user()), 403);

        return view('internal-audit.findings.create', [
            'engagement' => $request->integer('engagement') ? AuditEngagement::find($request->integer('engagement')) : null,
            'auditQuery' => $request->integer('query') ? AuditQuery::find($request->integer('query')) : null,
            'units' => Directorate::orderBy('name')->get(['id', 'name']), 'risks' => FindingRisk::options(),
            'days' => (int) Setting::get('internal_audit_response_days', 10),
            'registerRisks' => AuditRisk::open()->with('directorate')->orderBy('directorate_id')->orderByDesc('score')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'directorate_id' => ['required', 'integer', 'exists:directorates,id'],
            'audit_engagement_id' => ['nullable', 'integer', 'exists:internal_audit_engagements,id'], 'audit_query_id' => ['nullable', 'integer', 'exists:internal_audit_queries,id'],
            'audit_risk_id' => ['nullable', 'integer', 'exists:audit_risks,id'],
            'title' => ['required', 'string', 'max:255'], 'observation' => ['required', 'string', 'max:10000'], 'risk' => ['required', Rule::enum(FindingRisk::class)],
            'recommendation' => ['required', 'string', 'max:10000'], 'amount_involved' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
        ] + Attachments::rules(), Attachments::messages());
        $finding = $this->service->record($data, $request->user(), $request->file('attachments'));

        return redirect()->route('internal-audit.findings.show', $finding)->with('status', 'Finding '.$finding->number.' recorded. The head of '.$finding->directorate->name.' has been asked to respond.');
    }

    public function show(Request $request, InternalAuditFinding $finding): View
    {
        $user = $request->user();
        abort_unless(InternalAuditAccess::canSeeFinding($user, $finding), 403);
        $finding->load('directorate.head', 'owner', 'creator', 'closer', 'engagement', 'auditQuery', 'auditRisk', 'events.user', 'attachments');

        return view('internal-audit.findings.show', [
            'finding' => $finding, 'auditor' => InternalAuditAccess::isAuditor($user), 'manager' => InternalAuditAccess::isManager($user),
            'canRespond' => InternalAuditAccess::canRespond($user, $finding), 'canReportDone' => InternalAuditAccess::canReportDone($user, $finding),
            'officers' => User::active()->where('directorate_id', $finding->directorate_id)->orderBy('name')->get(['id', 'name', 'designation']),
        ]);
    }

    public function respond(Request $request, InternalAuditFinding $finding): RedirectResponse
    {
        $data = $request->validate([
            'management_response' => ['required', 'string', 'max:10000'], 'agreed_action' => ['required', 'string', 'max:5000'],
            'owner_id' => ['required', 'integer', 'exists:users,id'], 'target_on' => ['required', 'date'],
        ]);
        $this->service->respond($finding, $data, $request->user());

        return back()->with('status', 'Response sent to Internal Audit.');
    }

    public function done(Request $request, InternalAuditFinding $finding): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->reportDone($finding, $data['note'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Reported done. Internal Audit will verify it.');
    }

    public function verify(Request $request, InternalAuditFinding $finding): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:close,back'], 'note' => ['required', 'string', 'max:5000']]);
        $this->service->verify($finding, $data['decision'] === 'close', $data['note'], $request->user());

        return back()->with('status', $data['decision'] === 'close' ? 'Finding closed.' : 'Sent back to the department.');
    }

    public function acceptRisk(Request $request, InternalAuditFinding $finding): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']]);
        $this->service->acceptRisk($finding, $data['note'], $request->user());

        return back()->with('status', 'Closed as a risk management accepted.');
    }

    public function comment(Request $request, InternalAuditFinding $finding): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $this->service->comment($finding, $data['body'], $request->user());

        return back()->with('status', 'Recorded.');
    }

    public function attachment(Request $request, InternalAuditFinding $finding, Attachment $attachment): Response
    {
        abort_unless(InternalAuditAccess::canSeeFinding($request->user(), $finding), 403);

        return $this->download($request, $finding, $attachment);
    }
}
