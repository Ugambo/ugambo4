<?php

namespace App\Http\Controllers\InternalAudit;

use App\Enums\AuditQueryStatus;
use App\Models\Attachment;
use App\Models\AuditEngagement;
use App\Models\AuditQuery;
use App\Models\Directorate;
use App\Models\Setting;
use App\Models\User;
use App\Services\InternalAudit\InternalAuditPdf;
use App\Services\InternalAudit\QueryService;
use App\Support\Attachments;
use App\Support\InternalAuditAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Audit queries: issued by Internal Audit, answered by the department queried. */
class QueryController extends Base
{
    public function __construct(private QueryService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(InternalAuditAccess::seesMenu($user), 403);
        $auditor = InternalAuditAccess::isAuditor($user);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'directorate_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'in:open,overdue,to_me,raised,all,'.implode(',', array_keys(AuditQueryStatus::options()))],
        ]);
        $status = $filters['status'] ?? ($auditor ? 'open' : 'to_me');
        $queries = InternalAuditAccess::scopeQueries(AuditQuery::query(), $user)->with('directorate', 'addressee', 'raiser', 'voucher')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status === 'to_me', fn ($q) => $q->where('status', AuditQueryStatus::Issued->value)->where(fn ($w) => $w->where('addressed_to', $user->id)
                ->orWhereIn('directorate_id', InternalAuditAccess::headedIds($user) ?: [0])))
            ->when($status === 'raised', fn ($q) => $q->where('raised_by', $user->id))
            ->when(! in_array($status, ['open', 'overdue', 'to_me', 'raised', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['directorate_id'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('subject', 'like', "%{$t}%")))
            ->orderByRaw('case status when ? then 0 when ? then 1 when ? then 2 else 3 end', ['issued', 'replied', 'escalated'])
            ->orderBy('due_on')->latest('id')->paginate(25)->withQueryString();

        return view('internal-audit.queries.index', [
            'queries' => $queries, 'filters' => ['status' => $status] + $filters, 'auditor' => $auditor, 'statuses' => AuditQueryStatus::options(),
            'units' => InternalAuditAccess::seesAll($user) ? Directorate::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(InternalAuditAccess::isAuditor($request->user()), 403);
        $engagement = $request->integer('engagement') ? AuditEngagement::find($request->integer('engagement')) : null;

        return view('internal-audit.queries.create', [
            'engagement' => $engagement, 'units' => Directorate::with('head')->orderBy('name')->get(),
            'officers' => User::active()->whereNotNull('directorate_id')->orderBy('name')->get(['id', 'name', 'designation', 'directorate_id']),
            'days' => (int) Setting::get('internal_audit_query_days', 10),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'directorate_id' => ['required', 'integer', 'exists:directorates,id'], 'addressed_to' => ['nullable', 'integer', 'exists:users,id'],
            'audit_engagement_id' => ['nullable', 'integer', 'exists:internal_audit_engagements,id'],
            'subject' => ['required', 'string', 'max:255'], 'details' => ['required', 'string', 'max:10000'], 'days' => ['nullable', 'integer', 'between:1,60'],
        ] + Attachments::rules(), Attachments::messages());
        $query = $this->service->issue($data, $request->user(), $request->file('attachments'));

        return redirect()->route('internal-audit.queries.show', $query)->with('status', 'Query '.$query->number.' issued to '.$query->addressee->name.'.');
    }

    public function show(Request $request, AuditQuery $query): View
    {
        $user = $request->user();
        abort_unless(InternalAuditAccess::canSeeQuery($user, $query), 403);
        $query->load('directorate.head', 'addressee', 'raiser', 'replier', 'closer', 'engagement', 'voucher', 'findings', 'events.user', 'attachments');

        return view('internal-audit.queries.show', [
            'query' => $query, 'auditor' => InternalAuditAccess::isAuditor($user), 'manager' => InternalAuditAccess::isManager($user),
            'canReply' => InternalAuditAccess::canReply($user, $query), 'isEc' => $user->isEc(),
        ]);
    }

    public function reply(Request $request, AuditQuery $query): RedirectResponse
    {
        $data = $request->validate(['reply' => ['required', 'string', 'max:20000']] + Attachments::rules(), Attachments::messages());
        $this->service->reply($query, $data['reply'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Reply sent to Internal Audit.');
    }

    public function comment(Request $request, AuditQuery $query): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->comment($query, $data['body'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Recorded.');
    }

    public function requery(Request $request, AuditQuery $query): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']]);
        $this->service->requery($query, $data['note'], $request->user());

        return back()->with('status', 'Queried again.');
    }

    public function escalate(Request $request, AuditQuery $query): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']]);
        $this->service->escalate($query, $data['note'], $request->user());

        return back()->with('status', 'Referred to the Executive Chairman.');
    }

    public function close(Request $request, AuditQuery $query): RedirectResponse
    {
        $data = $request->validate(['outcome' => ['required', 'in:satisfactory,unsatisfactory'], 'note' => ['nullable', 'string', 'max:5000']]);
        $this->service->close($query, $data['outcome'], $data['note'] ?? null, $request->user());

        return back()->with('status', 'Query closed.');
    }

    public function pdf(Request $request, AuditQuery $query, InternalAuditPdf $pdf): Response
    {
        abort_unless(InternalAuditAccess::canSeeQuery($request->user(), $query), 403);

        return $pdf->query($query);
    }

    public function attachment(Request $request, AuditQuery $query, Attachment $attachment): Response
    {
        abort_unless(InternalAuditAccess::canSeeQuery($request->user(), $query), 403);

        return $this->download($request, $query, $attachment);
    }
}
