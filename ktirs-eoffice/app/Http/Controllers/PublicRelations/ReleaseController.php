<?php

namespace App\Http\Controllers\PublicRelations;

use App\Enums\PrCampaignStatus;
use App\Enums\PressReleaseStatus;
use App\Http\Controllers\Concerns\DownloadsUnitPapers;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\PrCampaign;
use App\Models\PressRelease;
use App\Models\PrRequest;
use App\Services\PublicRelations\PrPdf;
use App\Services\PublicRelations\PrService;
use App\Support\Attachments;
use App\Support\PrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Press releases: drafted by PR, approved by the EC (or the head of PR), issued to the media; all staff read the issued ones. */
class ReleaseController extends Controller
{
    use DownloadsUnitPapers;

    public function __construct(private PrService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $all = PrAccess::seesAll($user);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'year' => ['nullable', 'integer', 'between:2000,2100'],
            'status' => ['nullable', 'in:work,to_me,all,'.implode(',', array_keys(PressReleaseStatus::options()))]]);
        $status = $filters['status'] ?? ($all ? 'all' : 'issued');
        $releases = PressRelease::query()->with('drafter', 'approver')
            ->when(! $all, fn ($q) => $q->where(fn ($w) => $w->whereIn('status', [PressReleaseStatus::Issued->value, PressReleaseStatus::Withdrawn->value])
                ->orWhere('approver_id', $user->id)))
            ->when($status === 'work', fn ($q) => $q->whereIn('status', ['draft', 'submitted', 'returned', 'approved']))
            ->when($status === 'to_me', fn ($q) => $q->where('status', 'submitted')->where('approver_id', $user->id))
            ->when(! in_array($status, ['work', 'to_me', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['year'] ?? null, fn ($q, $y) => $q->whereYear('created_at', $y))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")))
            ->orderByRaw('coalesce(issued_at, submitted_at, created_at) desc')->latest('id')->paginate(25)->withQueryString();

        return view('pr.releases.index', ['releases' => $releases, 'filters' => ['status' => $status] + $filters, 'all' => $all,
            'officer' => PrAccess::isOfficer($user), 'statuses' => PressReleaseStatus::options()]);
    }

    public function create(Request $request): View
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $from = $request->integer('request') ? PrRequest::find($request->integer('request')) : null;

        return view('pr.releases.form', ['release' => new PressRelease(['title' => $from?->subject, 'campaign_id' => $request->integer('campaign') ?: null]),
            'from' => $from, 'campaigns' => $this->campaigns()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $data = $this->validated($request);
        $from = $request->integer('request_id') ? PrRequest::find($request->integer('request_id')) : null;
        $release = $this->service->draftRelease($data, $request->user(), $from);

        return redirect()->route('pr.releases.show', $release)->with('status', 'Draft saved as '.$release->number.'.');
    }

    public function show(Request $request, PressRelease $release): View
    {
        $user = $request->user();
        abort_unless(PrAccess::canSeeRelease($user, $release), 403);
        $release->load('drafter', 'approver', 'signer', 'issuer', 'campaign', 'requests.requester', 'coverage', 'events.user', 'attachments');
        $officer = PrAccess::isOfficer($user);

        return view('pr.releases.show', ['release' => $release, 'officer' => $officer, 'canDecide' => PrAccess::canDecide($user, $release),
            'seesWork' => PrAccess::seesAll($user) || $release->approver_id === $user->id]);
    }

    public function edit(Request $request, PressRelease $release): View
    {
        abort_unless(PrAccess::isOfficer($request->user()) && $release->isEditable(), 403);

        return view('pr.releases.form', ['release' => $release, 'from' => null, 'campaigns' => $this->campaigns()]);
    }

    public function update(Request $request, PressRelease $release): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $this->service->updateRelease($release, $this->validated($request), $request->user());

        return redirect()->route('pr.releases.show', $release)->with('status', 'Saved.');
    }

    public function submit(Request $request, PressRelease $release): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $this->service->submitRelease($release, $request->user());

        return back()->with('status', 'Sent to '.$release->fresh('approver')->approver?->name.' for approval.');
    }

    public function decide(Request $request, PressRelease $release): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'note' => ['nullable', 'required_if:decision,return', 'string', 'max:5000']],
            ['note.required_if' => 'Say what should change.']);
        $this->service->decideRelease($release, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'approve' ? 'Approved for issue.' : 'Returned for changes.');
    }

    public function issue(Request $request, PressRelease $release): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['outlets' => ['nullable', 'string', 'max:2000'], 'embargo_until' => ['nullable', 'date']]);
        $outlets = array_values(array_filter(array_map('trim', preg_split('/[\n,]+/', (string) ($data['outlets'] ?? '')))));
        $this->service->issueRelease($release, $outlets, isset($data['embargo_until']) ? Carbon::parse($data['embargo_until']) : null, $request->user());

        return back()->with('status', 'Issued. All staff can now read it.');
    }

    public function withdraw(Request $request, PressRelease $release): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']]);
        $this->service->withdrawRelease($release, $data['note'], $request->user());

        return back()->with('status', 'Withdrawn.');
    }

    public function comment(Request $request, PressRelease $release): RedirectResponse
    {
        $user = $request->user();
        abort_unless(PrAccess::seesAll($user) || $release->approver_id === $user->id, 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->comment($release, $data['body'], $request->file('attachments'), $user);

        return back()->with('status', 'Message added.');
    }

    public function pdf(Request $request, PressRelease $release, PrPdf $pdf): Response
    {
        abort_unless(PrAccess::canSeeRelease($request->user(), $release), 403);

        return $pdf->release($release);
    }

    public function attachment(Request $request, PressRelease $release, Attachment $attachment): Response
    {
        $user = $request->user();
        abort_unless(PrAccess::seesAll($user) || $release->approver_id === $user->id, 403);

        return $this->download($request, $release, $attachment, 'public_relations');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'], 'body' => ['required', 'string', 'max:100000'],
            'embargo_until' => ['nullable', 'date'], 'campaign_id' => ['nullable', 'integer', 'exists:pr_campaigns,id'],
        ]);
    }

    private function campaigns()
    {
        return PrCampaign::whereIn('status', [PrCampaignStatus::Draft->value, PrCampaignStatus::Submitted->value, PrCampaignStatus::Returned->value, PrCampaignStatus::Approved->value])
            ->orderByDesc('starts_on')->get(['id', 'number', 'title']);
    }
}
