<?php

namespace App\Http\Controllers\PublicRelations;

use App\Enums\PrCampaignStatus;
use App\Enums\PrChannel;
use App\Enums\PressReleaseStatus;
use App\Http\Controllers\Controller;
use App\Models\PrCalendarItem;
use App\Models\PrCampaign;
use App\Models\PressRelease;
use App\Services\PublicRelations\PrService;
use App\Support\PrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The publication calendar: what goes out, where and when, month by month. */
class CalendarController extends Controller
{
    public function __construct(private PrService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(PrAccess::seesAll($user), 403);
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'channel' => ['nullable', Rule::enum(PrChannel::class)]]);
        $month = Carbon::createFromFormat('Y-m-d', ($data['month'] ?? now()->format('Y-m')).'-01')->startOfDay();
        $items = PrCalendarItem::with('assignee', 'campaign', 'pressRelease')
            ->whereBetween('happens_on', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->when($data['channel'] ?? null, fn ($q, $c) => $q->where('channel', $c))
            ->orderBy('happens_on')->orderByRaw('time is null')->orderBy('time')->get();
        $edit = $request->integer('edit') ? $items->firstWhere('id', $request->integer('edit')) : null;

        return view('pr.calendar.index', [
            'month' => $month, 'days' => $items->groupBy(fn ($i) => $i->happens_on->toDateString()), 'count' => $items->count(),
            'late' => PrCalendarItem::where('status', 'planned')->where('happens_on', '<', today()->toDateString())->count(),
            'filters' => $data, 'channels' => PrChannel::options(), 'officer' => PrAccess::isOfficer($user), 'edit' => $edit,
            'officers' => PrAccess::officers(),
            'campaigns' => PrCampaign::whereIn('status', [PrCampaignStatus::Draft->value, PrCampaignStatus::Submitted->value, PrCampaignStatus::Returned->value, PrCampaignStatus::Approved->value])->orderByDesc('starts_on')->get(['id', 'number', 'title']),
            'releases' => PressRelease::whereIn('status', [PressReleaseStatus::Approved->value, PressReleaseStatus::Issued->value, PressReleaseStatus::Submitted->value, PressReleaseStatus::Draft->value])->latest('id')->limit(50)->get(['id', 'number', 'title']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $item = $this->service->addItem($this->validated($request), $request->user());

        return redirect()->route('pr.calendar.index', ['month' => $item->happens_on->format('Y-m')])->with('status', 'Added to the calendar.');
    }

    public function update(Request $request, PrCalendarItem $item): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $this->service->updateItem($item, $this->validated($request));

        return redirect()->route('pr.calendar.index', ['month' => $item->happens_on->format('Y-m')])->with('status', 'Saved.');
    }

    public function record(Request $request, PrCalendarItem $item): RedirectResponse
    {
        abort_unless(PrAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(PrCalendarItem::STATUSES))], 'outcome' => ['nullable', 'string', 'max:500']]);
        $this->service->recordItem($item, $data['status'], $data['outcome'] ?? null);

        return back()->with('status', 'Recorded.');
    }

    private function validated(Request $request): array
    {
        $officers = PrAccess::officers()->pluck('id')->all();

        return $request->validate([
            'happens_on' => ['required', 'date'], 'time' => ['nullable', 'date_format:H:i'], 'channel' => ['required', Rule::enum(PrChannel::class)],
            'title' => ['required', 'string', 'max:255'], 'outlet' => ['nullable', 'string', 'max:200'], 'details' => ['nullable', 'string', 'max:5000'],
            'campaign_id' => ['nullable', 'integer', 'exists:pr_campaigns,id'], 'press_release_id' => ['nullable', 'integer', 'exists:press_releases,id'],
            'assigned_to' => ['nullable', 'integer', Rule::in($officers)],
        ], ['assigned_to.in' => 'Choose an officer of Public Relations.']);
    }
}
