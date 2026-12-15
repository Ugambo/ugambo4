<?php

namespace App\Services\PublicRelations;

use App\Enums\CoverageTone;
use App\Enums\PrCampaignStatus;
use App\Enums\PrChannel;
use App\Enums\PressReleaseStatus;
use App\Enums\PrRequestKind;
use App\Enums\PrRequestStatus;
use App\Models\MediaCoverage;
use App\Models\PrCalendarItem;
use App\Models\PrCampaign;
use App\Models\PressRelease;
use App\Models\PrRequest;
use App\Models\Setting;
use App\Support\WorkingDays;

/** Public Relations reports, built as ['title', 'intro', 'tables' => [...]] for the screen and the CSV and PDF exports. */
class PrReportService
{
    public const REPORTS = [
        'releases' => ['Press releases', 'Press releases issued in the period, how long approval took, and the coverage each one got.'],
        'requests' => ['Requests from units', 'What units asked Public Relations for in the period, and how quickly it was taken up and done.'],
        'coverage' => ['Media coverage', 'Stories about KTIRS in the period by outlet and tone, and the responses made to negative stories.'],
        'campaigns' => ['Campaigns and calendar', 'Publicity campaigns that ran in the period, with their reach, and how much of the publication calendar was done.'],
    ];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];
        $from = $f['from'].' 00:00:00';
        $to = $f['to'].' 23:59:59';

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'releases' => $this->releases($from, $to),
            'requests' => $this->requests($from, $to),
            'coverage' => $this->coverage($f['from'], $f['to']),
            'campaigns' => $this->campaigns($f['from'], $f['to']),
        };
    }

    private static function pct(int $part, int $whole): string
    {
        return $whole > 0 ? number_format($part / $whole * 100, 1).'%' : '—';
    }

    private function releases(string $from, string $to): array
    {
        $releases = PressRelease::with('approver')->withCount('coverage')
            ->whereIn('status', [PressReleaseStatus::Issued->value, PressReleaseStatus::Withdrawn->value])->whereBetween('issued_at', [$from, $to])->orderBy('issued_at')->get();
        $rows = $releases->map(fn ($r) => [
            ['text' => $r->number, 'url' => route('pr.releases.show', $r)], $r->title, $r->issued_at->format('j M Y'),
            $r->submitted_at && $r->decided_at ? WorkingDays::between($r->submitted_at, $r->decided_at) : '—',
            $r->approver?->name ?? '—', count($r->outlets ?? []), $r->coverage_count, $r->status->label(),
        ])->all();
        $waiting = PressRelease::with('approver')->where('status', PressReleaseStatus::Submitted->value)->orderBy('submitted_at')->get()->map(fn ($r) => [
            ['text' => $r->number, 'url' => route('pr.releases.show', $r)], $r->title, $r->submitted_at?->format('j M Y'), $r->approver?->name ?? '—',
            $r->submitted_at ? WorkingDays::between($r->submitted_at, now()) : '—',
        ])->all();

        return ['tables' => [
            ['title' => 'Issued in the period', 'rows' => $rows,
                'columns' => [['Release', 'left'], ['Title', 'left'], ['Issued', 'left'], ['Working days to approve', 'right'], ['Approved by', 'left'], ['Outlets', 'right'], ['Stories', 'right'], ['Status', 'left']],
                'foot' => ['Total', $releases->count(), '', '', '', $releases->sum(fn ($r) => count($r->outlets ?? [])), $releases->sum('coverage_count'), $releases->where('status', PressReleaseStatus::Withdrawn)->count().' withdrawn']],
            ['title' => 'Waiting for approval now', 'rows' => $waiting, 'columns' => [['Release', 'left'], ['Title', 'left'], ['Sent', 'left'], ['With', 'left'], ['Working days waiting', 'right']]],
        ]];
    }

    private function requests(string $from, string $to): array
    {
        $requests = PrRequest::with('directorate')->whereBetween('created_at', [$from, $to])->get();
        $days = (int) Setting::get('pr_request_days', 2);
        $byUnit = $requests->groupBy(fn ($r) => $r->directorate?->name ?? '—')->sortKeys()->map(fn ($g, $unit) => [
            $unit, $g->count(), $g->where('status', PrRequestStatus::New)->count(), $g->where('status', PrRequestStatus::Accepted)->count(),
            $g->where('status', PrRequestStatus::Done)->count(), $g->where('status', PrRequestStatus::Declined)->count(),
        ])->values()->all();
        $byKind = collect(PrRequestKind::cases())->map(fn ($k) => [$k->label(), $requests->where('kind', $k)->count(), $requests->where('kind', $k)->where('status', PrRequestStatus::Done)->count()])
            ->filter(fn ($r) => $r[1] > 0)->values()->all();
        $late = PrRequest::with('directorate', 'requester')->where('status', PrRequestStatus::New->value)->where('created_at', '<', WorkingDays::overdueCutoff($days))
            ->orderBy('created_at')->get()->map(fn ($r) => [['text' => $r->number, 'url' => route('pr.requests.show', $r)], $r->subject, $r->directorate?->name ?? '—', $r->created_at->format('j M Y')])->all();

        return ['tables' => [
            ['title' => 'By unit', 'rows' => $byUnit, 'columns' => [['Unit', 'left'], ['Requests', 'right'], ['New', 'right'], ['Taken up', 'right'], ['Done', 'right'], ['Declined', 'right']],
                'foot' => ['Total', $requests->count(), $requests->where('status', PrRequestStatus::New)->count(), $requests->where('status', PrRequestStatus::Accepted)->count(), $requests->where('status', PrRequestStatus::Done)->count(), $requests->where('status', PrRequestStatus::Declined)->count()]],
            ['title' => 'By kind', 'rows' => $byKind, 'columns' => [['Asked for', 'left'], ['Requests', 'right'], ['Done', 'right']]],
            ['title' => 'Not taken up within '.$days.' working days (now)', 'rows' => $late, 'columns' => [['Request', 'left'], ['Subject', 'left'], ['Unit', 'left'], ['Asked', 'left']]],
        ]];
    }

    private function coverage(string $from, string $to): array
    {
        $stories = MediaCoverage::whereBetween('published_on', [$from, $to])->get();
        $tones = CoverageTone::cases();
        $byOutlet = $stories->groupBy('outlet')->sortKeys()->map(fn ($g, $outlet) => [
            $outlet, $g->first()->medium->label(), $g->count(), ...array_map(fn ($t) => $g->where('tone', $t)->count(), $tones),
        ])->values()->all();
        $negative = $stories->where('tone', CoverageTone::Negative)->sortBy('published_on')->map(fn ($s) => [
            ['text' => $s->headline, 'url' => route('pr.coverage.show', $s)], $s->outlet, $s->published_on->format('j M Y'),
            match ($s->response_status) {
                'done' => 'Responded', 'needed' => 'Response needed', default => 'No response'
            },
        ])->values()->all();
        $positive = $stories->where('tone', CoverageTone::Positive)->count();

        return ['tables' => [
            ['title' => 'By outlet', 'rows' => $byOutlet,
                'columns' => [['Outlet', 'left'], ['Medium', 'left'], ['Stories', 'right'], ...array_map(fn ($t) => [$t->label(), 'right'], $tones)],
                'foot' => ['Total', '', $stories->count(), ...array_map(fn ($t) => $stories->where('tone', $t)->count(), $tones)],
                'note' => 'Positive: '.self::pct($positive, $stories->count()).' of stories.'],
            ['title' => 'Negative stories', 'rows' => $negative, 'columns' => [['Headline', 'left'], ['Outlet', 'left'], ['Published', 'left'], ['Response', 'left']]],
        ]];
    }

    private function campaigns(string $from, string $to): array
    {
        $campaigns = PrCampaign::withCount('coverage', 'releases')->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)
            ->whereNotIn('status', [PrCampaignStatus::Draft->value])->orderBy('starts_on')->get();
        $rows = $campaigns->map(fn ($c) => [
            ['text' => $c->number, 'url' => route('pr.campaigns.show', $c)], $c->title, $c->starts_on->format('j M').' to '.$c->ends_on->format('j M Y'),
            implode(', ', $c->channelLabels()), $c->budget !== null ? number_format((float) $c->budget, 2) : '—', $c->releases_count, $c->coverage_count, $c->reach ?: '—', $c->status->label(),
        ])->all();
        $items = PrCalendarItem::whereBetween('happens_on', [$from, $to])->get();
        $past = $items->filter(fn ($i) => $i->happens_on->lt(today()));
        $calendar = collect(PrChannel::cases())->map(fn ($ch) => [
            $ch->label(), $items->where('channel', $ch)->count(), $items->where('channel', $ch)->where('status', 'done')->count(),
            $items->where('channel', $ch)->where('status', 'cancelled')->count(), $items->where('channel', $ch)->filter->isLate()->count(),
        ])->filter(fn ($r) => $r[1] > 0)->values()->all();

        return ['tables' => [
            ['title' => 'Campaigns running in the period', 'rows' => $rows,
                'columns' => [['Campaign', 'left'], ['Title', 'left'], ['Runs', 'left'], ['Channels', 'left'], ['Budget (₦)', 'right'], ['Releases', 'right'], ['Stories', 'right'], ['Reach', 'left'], ['Status', 'left']]],
            ['title' => 'Publication calendar', 'rows' => $calendar, 'columns' => [['Channel', 'left'], ['Planned', 'right'], ['Done', 'right'], ['Cancelled', 'right'], ['Not recorded', 'right']],
                'foot' => ['Total', $items->count(), $items->where('status', 'done')->count(), $items->where('status', 'cancelled')->count(), $items->filter->isLate()->count()],
                'note' => 'Done: '.self::pct($past->where('status', 'done')->count(), $past->count()).' of the items whose date has passed.'],
        ]];
    }
}
