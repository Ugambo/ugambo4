<?php

namespace App\Http\Controllers\PublicRelations;

use App\Enums\PrRequestKind;
use App\Enums\PrRequestStatus;
use App\Http\Controllers\Concerns\DownloadsUnitPapers;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\PrRequest;
use App\Models\User;
use App\Services\PublicRelations\PrService;
use App\Support\Attachments;
use App\Support\PrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Requests to Public Relations from any unit: a press release, publicity, a media appearance, coverage of an event. */
class RequestController extends Controller
{
    use DownloadsUnitPapers;

    public function __construct(private PrService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $officer = PrAccess::isOfficer($user);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', Rule::enum(PrRequestKind::class)],
            'status' => ['nullable', 'in:open,mine,all,'.implode(',', array_keys(PrRequestStatus::options()))],
        ]);
        $status = $filters['status'] ?? ($officer ? 'open' : 'all');
        $requests = PrAccess::scopeRequests(PrRequest::query(), $user)->with('requester', 'directorate', 'handler')
            ->when($status === 'open', fn ($q) => $q->whereIn('status', [PrRequestStatus::New->value, PrRequestStatus::Accepted->value]))
            ->when($status === 'mine', fn ($q) => $q->where(fn ($w) => $w->where('requested_by', $user->id)->orWhere('handled_by', $user->id)))
            ->when(! in_array($status, ['open', 'mine', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('subject', 'like', "%{$t}%")))
            ->orderByRaw('case status when ? then 0 when ? then 1 else 2 end', ['new', 'accepted'])
            ->orderByRaw('needed_by is null')->orderBy('needed_by')->latest('id')->paginate(25)->withQueryString();

        return view('pr.requests.index', ['requests' => $requests, 'filters' => ['status' => $status] + $filters, 'officer' => $officer,
            'kinds' => PrRequestKind::options(), 'statuses' => PrRequestStatus::options()]);
    }

    public function create(): View
    {
        return view('pr.requests.create', ['kinds' => PrRequestKind::options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(PrRequestKind::class)], 'subject' => ['required', 'string', 'max:255'],
            'details' => ['required', 'string', 'max:10000'], 'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
        ] + Attachments::rules(), Attachments::messages());
        $pr = $this->service->request($data, $request->user());
        Attachments::storeMany($request->file('attachments'), $pr, $request->user(), 'request');

        return redirect()->route('pr.requests.show', $pr)->with('status', 'Sent to Public Relations as '.$pr->number.'.');
    }

    public function show(Request $request, PrRequest $prRequest): View
    {
        $user = $request->user();
        abort_unless(PrAccess::canSeeRequest($user, $prRequest), 403);
        $prRequest->load('requester', 'directorate', 'handler', 'pressRelease', 'campaign', 'events.user', 'attachments');

        return view('pr.requests.show', ['pr' => $prRequest, 'officer' => PrAccess::isOfficer($user),
            'officers' => PrAccess::isOfficer($user) ? PrAccess::officers() : collect()]);
    }

    public function takeUp(Request $request, PrRequest $prRequest): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['handled_by' => ['required', 'integer', 'exists:users,id']]);
        $this->service->takeUp($prRequest, User::findOrFail($data['handled_by']), $request->user());

        return back()->with('status', 'Taken up.');
    }

    public function close(Request $request, PrRequest $prRequest): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['outcome' => ['required', 'in:done,declined'], 'response' => ['nullable', 'required_if:outcome,declined', 'string', 'max:5000']],
            ['response.required_if' => 'Say why it is declined.']);
        $data['outcome'] === 'done'
            ? $this->service->complete($prRequest, $data['response'] ?? null, $request->user())
            : $this->service->decline($prRequest, $data['response'], $request->user());

        return back()->with('status', $data['outcome'] === 'done' ? 'Marked done.' : 'Declined.');
    }

    public function comment(Request $request, PrRequest $prRequest): RedirectResponse
    {
        abort_unless(PrAccess::canSeeRequest($request->user(), $prRequest), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->comment($prRequest, $data['body'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Message added.');
    }

    public function attachment(Request $request, PrRequest $prRequest, Attachment $attachment): Response
    {
        abort_unless(PrAccess::canSeeRequest($request->user(), $prRequest), 403);

        return $this->download($request, $prRequest, $attachment, 'public_relations');
    }
}
