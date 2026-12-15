<?php

namespace App\Http\Controllers\Planning;

use App\Enums\DataRequestStatus;
use App\Http\Controllers\Concerns\DownloadsUnitPapers;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\DataRequest;
use App\Models\User;
use App\Services\Planning\PlanningService;
use App\Support\Attachments;
use App\Support\PlanningAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Requests for data and statistics, from units of the Service or from outside it. */
class DataRequestController extends Controller
{
    use DownloadsUnitPapers;

    public function __construct(private PlanningService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $officer = PlanningAccess::isOfficer($user);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'source' => ['nullable', 'in:internal,external'],
            'status' => ['nullable', Rule::in(array_merge(['open', 'mine', 'all'], array_keys(DataRequestStatus::options())))],
        ]);
        $status = $filters['status'] ?? ($officer ? 'open' : 'all');
        $requests = PlanningAccess::scopeRequests(DataRequest::query(), $user)->with('requester', 'directorate', 'assignee')
            ->when($status === 'open', fn ($q) => $q->whereNotIn('status', [DataRequestStatus::Sent->value, DataRequestStatus::Declined->value]))
            ->when($status === 'mine', fn ($q) => $q->where(fn ($w) => $w->where('requested_by', $user->id)->orWhere('assigned_to', $user->id)->orWhere('approver_id', $user->id)))
            ->when(! in_array($status, ['open', 'mine', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['source'] ?? null, fn ($q, $s) => $q->where('source', $s))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('subject', 'like', "%{$t}%")->orWhere('organisation', 'like', "%{$t}%")))
            ->orderByRaw('closed_at is not null')->orderBy('needed_by')->latest('id')->paginate(25)->withQueryString();

        return view('planning.requests.index', ['requests' => $requests, 'filters' => ['status' => $status] + $filters, 'officer' => $officer, 'statuses' => DataRequestStatus::options()]);
    }

    public function create(Request $request): View
    {
        return view('planning.requests.create', ['officer' => PlanningAccess::isOfficer($request->user())]);
    }

    public function store(Request $request): RedirectResponse
    {
        $officer = PlanningAccess::isOfficer($request->user());
        $data = $request->validate([
            'source' => ['nullable', Rule::in($officer ? ['internal', 'external'] : ['internal'])],
            'requester_name' => ['nullable', 'string', 'max:150'], 'organisation' => ['nullable', 'required_if:source,external', 'string', 'max:200'],
            'contact' => ['nullable', 'string', 'max:150'], 'subject' => ['required', 'string', 'max:255'], 'details' => ['required', 'string', 'max:10000'],
            'purpose' => ['nullable', 'string', 'max:300'], 'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
        ] + Attachments::rules(), ['organisation.required_if' => 'Name the body asking.'] + Attachments::messages());
        $dr = $this->service->request($data, $request->file('attachments'), $request->user());

        return redirect()->route('planning.requests.show', $dr)->with('status', ($dr->isExternal() ? 'Logged' : 'Sent to Planning, Research & Statistics').' as '.$dr->number.'.');
    }

    public function show(Request $request, DataRequest $dataRequest): View
    {
        $user = $request->user();
        abort_unless(PlanningAccess::canSeeRequest($user, $dataRequest), 403);
        $dataRequest->load('requester', 'directorate', 'assignee', 'approver', 'logger', 'events.user', 'attachments');
        $officer = PlanningAccess::isOfficer($user);

        return view('planning.requests.show', ['dr' => $dataRequest, 'officer' => $officer, 'officers' => $officer ? PlanningAccess::officers() : collect(),
            'canApprove' => PlanningAccess::canApprove($user, $dataRequest)]);
    }

    public function assign(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['assigned_to' => ['required', 'integer', 'exists:users,id']]);
        $this->service->assign($dataRequest, User::findOrFail($data['assigned_to']), $request->user());

        return back()->with('status', 'Assigned.');
    }

    public function submit(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']] + Attachments::rules(), Attachments::messages());
        Attachments::storeMany($request->file('attachments'), $dataRequest, $request->user(), 'data');
        $this->service->submitForApproval($dataRequest, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Sent for approval to release.');
    }

    public function decide(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,refuse'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->service->decide($dataRequest, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'approve' ? 'Release approved.' : 'Release not approved.');
    }

    public function close(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['outcome' => ['required', 'in:sent,declined'], 'response' => ['required', 'string', 'max:5000']] + Attachments::rules(),
            ['response.required' => 'Say what was sent, or why it is declined.'] + Attachments::messages());
        $data['outcome'] === 'sent'
            ? $this->service->send($dataRequest, $data['response'], $request->file('attachments'), $request->user())
            : $this->service->decline($dataRequest, $data['response'], $request->user());

        return back()->with('status', $data['outcome'] === 'sent' ? 'Marked sent.' : 'Declined.');
    }

    public function comment(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        abort_unless(PlanningAccess::canSeeRequest($request->user(), $dataRequest), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->comment($dataRequest, $data['body'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Message added.');
    }

    public function attachment(Request $request, DataRequest $dataRequest, Attachment $attachment): Response
    {
        abort_unless(PlanningAccess::canSeeRequest($request->user(), $dataRequest), 403);

        return $this->download($request, $dataRequest, $attachment, 'planning');
    }
}
