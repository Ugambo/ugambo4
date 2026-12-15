<?php

namespace App\Http\Controllers\PublicRelations;

use App\Enums\PrCampaignStatus;
use App\Enums\PrChannel;
use App\Http\Controllers\Concerns\DownloadsUnitPapers;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\PrCampaign;
use App\Models\PrRequest;
use App\Services\PublicRelations\PrService;
use App\Support\Attachments;
use App\Support\PrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Publicity campaigns: planned by PR, approved by the Executive Chairman, reported on when done. */
class CampaignController extends Controller
{
    use DownloadsUnitPapers;

    public function __construct(private PrService $service) {}

    public function index(Request $request): View
    {
        abort_unless(PrAccess::seesAll($request->user()), 403);
        $filters = $request->validate(['status' => ['nullable', 'in:current,all,'.implode(',', array_keys(PrCampaignStatus::options()))], 'q' => ['nullable', 'string', 'max:100']]);
        $status = $filters['status'] ?? 'current';
        $campaigns = PrCampaign::query()->with('creator')->withCount('items', 'releases', 'coverage')
            ->when($status === 'current', fn ($q) => $q->whereNotIn('status', [PrCampaignStatus::Completed->value, PrCampaignStatus::Cancelled->value]))
            ->when(! in_array($status, ['current', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")))
            ->orderByDesc('starts_on')->latest('id')->paginate(25)->withQueryString();

        return view('pr.campaigns.index', ['campaigns' => $campaigns, 'filters' => ['status' => $status] + $filters,
            'officer' => PrAccess::isOfficer($request->user()), 'statuses' => PrCampaignStatus::options()]);
    }

    public function create(Request $request): View
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $from = $request->integer('request') ? PrRequest::find($request->integer('request')) : null;

        return view('pr.campaigns.form', ['campaign' => new PrCampaign(['title' => $from?->subject, 'objective' => $from?->details, 'channels' => []]),
            'from' => $from, 'channels' => PrChannel::options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $from = $request->integer('request_id') ? PrRequest::find($request->integer('request_id')) : null;
        $campaign = $this->service->createCampaign($this->validated($request), $request->user(), $from);

        return redirect()->route('pr.campaigns.show', $campaign)->with('status', 'Campaign '.$campaign->number.' planned. Add its items to the publication calendar.');
    }

    public function show(Request $request, PrCampaign $campaign): View
    {
        $user = $request->user();
        abort_unless(PrAccess::seesAll($user), 403);
        $campaign->load('creator', 'decider', 'items.assignee', 'releases', 'coverage', 'events.user', 'attachments');

        return view('pr.campaigns.show', ['campaign' => $campaign, 'officer' => PrAccess::isOfficer($user), 'isEc' => $user->isEc(),
            'requests' => PrRequest::where('campaign_id', $campaign->id)->with('requester')->get()]);
    }

    public function edit(Request $request, PrCampaign $campaign): View
    {
        abort_unless(PrAccess::isOfficer($request->user()) && $campaign->isEditable(), 403);

        return view('pr.campaigns.form', ['campaign' => $campaign, 'from' => null, 'channels' => PrChannel::options()]);
    }

    public function update(Request $request, PrCampaign $campaign): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $this->service->updateCampaign($campaign, $this->validated($request), $request->user());

        return redirect()->route('pr.campaigns.show', $campaign)->with('status', 'Saved.');
    }

    public function submit(Request $request, PrCampaign $campaign): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $this->service->submitCampaign($campaign, $request->user());

        return back()->with('status', 'Sent to the Executive Chairman for approval.');
    }

    public function decide(Request $request, PrCampaign $campaign): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'note' => ['nullable', 'required_if:decision,return', 'string', 'max:5000']],
            ['note.required_if' => 'Say what should change.']);
        $this->service->decideCampaign($campaign, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'approve' ? 'Approved.' : 'Returned for changes.');
    }

    public function complete(Request $request, PrCampaign $campaign): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['report' => ['required', 'string', 'max:20000'], 'reach' => ['nullable', 'string', 'max:300']] + Attachments::rules(), Attachments::messages());
        $this->service->completeCampaign($campaign, $data['report'], $data['reach'] ?? null, $request->user());
        Attachments::storeMany($request->file('attachments'), $campaign, $request->user(), 'report');

        return back()->with('status', 'Campaign completed and reported.');
    }

    public function cancel(Request $request, PrCampaign $campaign): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']]);
        $this->service->cancelCampaign($campaign, $data['note'], $request->user());

        return back()->with('status', 'Cancelled.');
    }

    public function comment(Request $request, PrCampaign $campaign): RedirectResponse
    {
        abort_unless(PrAccess::seesAll($request->user()), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->comment($campaign, $data['body'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Message added.');
    }

    public function attachment(Request $request, PrCampaign $campaign, Attachment $attachment): Response
    {
        abort_unless(PrAccess::seesAll($request->user()), 403);

        return $this->download($request, $campaign, $attachment, 'public_relations');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'], 'objective' => ['required', 'string', 'max:10000'], 'audience' => ['nullable', 'string', 'max:300'],
            'channels' => ['required', 'array', 'min:1'], 'channels.*' => [Rule::enum(PrChannel::class)],
            'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on'], 'budget' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ], ['channels.required' => 'Choose at least one channel.']);
    }
}
