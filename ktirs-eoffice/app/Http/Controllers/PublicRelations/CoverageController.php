<?php

namespace App\Http\Controllers\PublicRelations;

use App\Enums\CoverageTone;
use App\Enums\PrChannel;
use App\Http\Controllers\Concerns\DownloadsUnitPapers;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\MediaCoverage;
use App\Models\PrCampaign;
use App\Models\PressRelease;
use App\Services\PublicRelations\PrService;
use App\Support\Attachments;
use App\Support\PrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Media coverage of KTIRS: the stories, their tone, the clipping, and any response the Service makes. */
class CoverageController extends Controller
{
    use DownloadsUnitPapers;

    public function __construct(private PrService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(PrAccess::seesCoverage($user), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'tone' => ['nullable', Rule::enum(CoverageTone::class)], 'medium' => ['nullable', Rule::enum(PrChannel::class)],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'response' => ['nullable', 'in:needed,done'],
        ]);
        $stories = MediaCoverage::with('pressRelease', 'campaign')
            ->when($filters['tone'] ?? null, fn ($q, $t) => $q->where('tone', $t))
            ->when($filters['medium'] ?? null, fn ($q, $m) => $q->where('medium', $m))
            ->when($filters['response'] ?? null, fn ($q, $r) => $q->where('response_status', $r))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('published_on', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('published_on', '<=', $d))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('headline', 'like', "%{$t}%")->orWhere('outlet', 'like', "%{$t}%")))
            ->orderByDesc('published_on')->latest('id')->paginate(25)->withQueryString();

        return view('pr.coverage.index', ['stories' => $stories, 'filters' => $filters, 'officer' => PrAccess::isOfficer($user),
            'tones' => CoverageTone::options(), 'media' => PrChannel::options()]);
    }

    public function create(Request $request): View
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);

        return view('pr.coverage.form', ['story' => new MediaCoverage(['published_on' => today(), 'tone' => CoverageTone::Neutral,
            'press_release_id' => $request->integer('release') ?: null, 'campaign_id' => $request->integer('campaign') ?: null]), ...$this->lists()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $data = $this->validated($request);
        $story = $this->service->recordCoverage($data, $request->boolean('needs_response'), $request->file('attachments') ?? [], $request->user());

        return redirect()->route('pr.coverage.show', $story)->with('status', 'Coverage recorded.');
    }

    public function show(Request $request, MediaCoverage $coverage): View
    {
        $user = $request->user();
        abort_unless(PrAccess::seesCoverage($user), 403);
        $coverage->load('pressRelease', 'campaign', 'recorder', 'responder', 'events.user', 'attachments');

        return view('pr.coverage.show', ['story' => $coverage, 'officer' => PrAccess::isOfficer($user)]);
    }

    public function edit(Request $request, MediaCoverage $coverage): View
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);

        return view('pr.coverage.form', ['story' => $coverage, ...$this->lists()]);
    }

    public function update(Request $request, MediaCoverage $coverage): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $this->service->updateCoverage($coverage, $this->validated($request), $request->boolean('needs_response'), $request->user());
        Attachments::storeMany($request->file('attachments'), $coverage, $request->user(), 'clipping');

        return redirect()->route('pr.coverage.show', $coverage)->with('status', 'Saved.');
    }

    public function respond(Request $request, MediaCoverage $coverage): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['response_note' => ['required', 'string', 'max:5000']]);
        $this->service->respond($coverage, $data['response_note'], $request->user());

        return back()->with('status', 'Response recorded.');
    }

    public function comment(Request $request, MediaCoverage $coverage): RedirectResponse
    {
        abort_unless(PrAccess::seesCoverage($request->user()), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->comment($coverage, $data['body'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Message added.');
    }

    public function attachment(Request $request, MediaCoverage $coverage, Attachment $attachment): Response
    {
        abort_unless(PrAccess::seesCoverage($request->user()), 403);

        return $this->download($request, $coverage, $attachment, 'public_relations');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'published_on' => ['required', 'date', 'before_or_equal:today'], 'outlet' => ['required', 'string', 'max:200'], 'medium' => ['required', Rule::enum(PrChannel::class)],
            'headline' => ['required', 'string', 'max:255'], 'url' => ['nullable', 'url:http,https', 'max:500'], 'summary' => ['nullable', 'string', 'max:10000'],
            'tone' => ['required', Rule::enum(CoverageTone::class)], 'press_release_id' => ['nullable', 'integer', 'exists:press_releases,id'],
            'campaign_id' => ['nullable', 'integer', 'exists:pr_campaigns,id'],
        ] + Attachments::rules(), Attachments::messages());
        unset($data['attachments']);

        return $data;
    }

    private function lists(): array
    {
        return ['tones' => CoverageTone::options(), 'media' => PrChannel::options(),
            'releases' => PressRelease::whereIn('status', ['issued', 'withdrawn'])->latest('issued_at')->limit(100)->get(['id', 'number', 'title']),
            'campaigns' => PrCampaign::latest('starts_on')->limit(50)->get(['id', 'number', 'title'])];
    }
}
