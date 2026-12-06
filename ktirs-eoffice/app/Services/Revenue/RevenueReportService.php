<?php

namespace App\Services\Revenue;

use App\Enums\ReturnStatus;
use App\Models\RevenueCentre;
use App\Models\RevenueReturn;
use App\Models\RevenueReturnLine;
use App\Models\RevenueTarget;
use App\Models\TaxHead;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Revenue reports, each built as ['title', 'intro', 'tables' => [...]] for the screen and the
 * CSV and PDF exports. Filters: year, from and to (months), centres (ids in view, null = all),
 * centre (one office), basis ('accepted', the default, or 'received': also counts returns
 * submitted or verified but not yet accepted).
 */
class RevenueReportService
{
    public const REPORTS = [
        'performance' => ['Performance against target', 'What each office collected against its target in the period, ranked by achievement.'],
        'heads' => ['Collections by tax head', 'What was collected under each tax head against target in the period.'],
        'trend' => ['Monthly trend', 'Target and collections month by month through the year, with the running total.'],
        'status' => ['Return status and late returns', 'Where each office\'s return for the last month of the period stands, and which are late.'],
    ];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'performance' => $this->performance($f),
            'heads' => $this->heads($f),
            'trend' => $this->trend($f),
            'status' => $this->status($f),
        };
    }

    /** Defaults: this year, January to the last month (or December for a past year). */
    public static function period(?int $year, ?int $from, ?int $to): array
    {
        $last = CarbonImmutable::now()->subMonthNoOverflow();
        $year = $year ?: CarbonImmutable::now()->year;
        $lastMonth = $year < $last->year ? 12 : ($year === $last->year ? $last->month : 1);
        $from = min(max($from ?: 1, 1), 12);
        $to = min(max($to ?: $lastMonth, $from), 12);

        return ['year' => $year, 'from' => $from, 'to' => $to];
    }

    public static function periodLabel(array $f): string
    {
        $a = CarbonImmutable::create($f['year'], $f['from'], 1);
        $b = CarbonImmutable::create($f['year'], $f['to'], 1);

        return $f['from'] === $f['to'] ? $a->format('F Y') : $a->format('M').' – '.$b->format('M Y');
    }

    private function performance(array $f): array
    {
        $centres = $this->centres($f);
        $targets = $this->targetQuery($f)->selectRaw('revenue_centre_id, sum(amount) as total')->groupBy('revenue_centre_id')->pluck('total', 'revenue_centre_id');
        $returns = $this->returnQuery($f)->get()->groupBy('revenue_centre_id');

        $rows = $centres->map(function (RevenueCentre $c) use ($targets, $returns, $f) {
            $mine = $returns[$c->id] ?? collect();
            $target = (float) ($targets[$c->id] ?? 0);
            $collected = (float) $mine->sum('total_collected');

            return [
                'centre' => $c, 'target' => $target, 'collected' => $collected, 'banked' => (float) $mine->sum('total_banked'),
                'returns' => $mine->count(), 'months' => $f['to'] - $f['from'] + 1,
                'ratio' => $target > 0 ? $collected / $target : null,
            ];
        })->sortByDesc(fn ($r) => [$r['ratio'] ?? -1, $r['collected']])->values();

        // Sorted best first, offices without a target last: the position is the rank
        $table = $rows->map(fn ($r, $i) => [
            $r['ratio'] !== null ? $i + 1 : '—',
            ['text' => $r['centre']->name, 'url' => route('revenue.reports', ['report' => 'trend', 'year' => $f['year'], 'centre' => $r['centre']->id]), 'plain' => true],
            self::money($r['target']), self::money($r['collected']), self::percent($r['collected'], $r['target']),
            self::money($r['collected'] - $r['target']), self::money($r['banked']), $r['returns'].' of '.$r['months'],
        ])->all();
        $t = $rows->sum('target');
        $c = $rows->sum('collected');

        return ['tables' => [[
            'title' => 'Offices', 'rows' => $table,
            'columns' => [['Rank', 'right'], ['Office', 'left'], ['Target', 'right'], ['Collected', 'right'], ['Achieved', 'right'], ['Above (below) target', 'right'], ['Banked', 'right'], ['Returns', 'right']],
            'foot' => $rows->isNotEmpty() ? ['', 'Total', self::money($t), self::money($c), self::percent($c, $t), self::money($c - $t), self::money($rows->sum('banked')), $rows->sum('returns')] : null,
            'note' => $this->basisNote($f),
        ]]];
    }

    private function heads(array $f): array
    {
        $targets = $this->targetQuery($f)->selectRaw('tax_head_id, sum(amount) as total')->groupBy('tax_head_id')->pluck('total', 'tax_head_id');
        $lines = RevenueReturnLine::whereIn('revenue_return_id', $this->returnQuery($f)->select('id'))
            ->selectRaw('tax_head_id, sum(collected) as collected, sum(banked) as banked, sum(coalesce(receipts, 0)) as receipts')
            ->groupBy('tax_head_id')->get()->keyBy('tax_head_id');
        $heads = TaxHead::ordered()->get()->filter(fn ($h) => $h->is_active || isset($targets[$h->id]) || isset($lines[$h->id]));
        $total = (float) $lines->sum('collected');

        $rows = $heads->map(fn (TaxHead $h) => [
            $h->code, $h->name, $h->category->label(),
            self::money($targets[$h->id] ?? 0), self::money($lines[$h->id]->collected ?? 0),
            self::percent((float) ($lines[$h->id]->collected ?? 0), (float) ($targets[$h->id] ?? 0)),
            $total > 0 ? number_format((float) ($lines[$h->id]->collected ?? 0) / $total * 100, 1).'%' : '—',
            self::money($lines[$h->id]->banked ?? 0), number_format((int) ($lines[$h->id]->receipts ?? 0)),
        ])->values()->all();
        $t = (float) $targets->sum();

        return ['tables' => [[
            'title' => 'Tax heads', 'rows' => $rows,
            'columns' => [['Code', 'left'], ['Tax head', 'left'], ['Category', 'left'], ['Target', 'right'], ['Collected', 'right'], ['Achieved', 'right'], ['Share', 'right'], ['Banked', 'right'], ['Receipts', 'right']],
            'foot' => ['', 'Total', '', self::money($t), self::money($total), self::percent($total, $t), $total > 0 ? '100%' : '—', self::money($lines->sum('banked')), number_format((int) $lines->sum('receipts'))],
            'note' => $this->basisNote($f),
        ]]];
    }

    private function trend(array $f): array
    {
        $f['from'] = 1;
        $f['to'] = 12;
        $targets = $this->targetQuery($f)->selectRaw('month, sum(amount) as total')->groupBy('month')->pluck('total', 'month');
        $returns = $this->returnQuery($f)->get()->groupBy('month');
        $offices = $this->centres($f)->count();

        $runT = 0.0;
        $runC = 0.0;
        $rows = [];
        foreach (range(1, 12) as $m) {
            $t = (float) ($targets[$m] ?? 0);
            $c = (float) ($returns[$m] ?? collect())->sum('total_collected');
            $runT += $t;
            $runC += $c;
            $rows[] = [CarbonImmutable::create($f['year'], $m, 1)->format('F'), self::money($t), self::money($c), self::percent($c, $t),
                self::money($runT), self::money($runC), self::percent($runC, $runT), ($returns[$m] ?? collect())->count().' of '.$offices];
        }

        return ['tables' => [[
            'title' => $f['year'].(($f['centre'] ?? null) ? ': '.RevenueCentre::find($f['centre'])?->name : ': all offices in view'), 'rows' => $rows,
            'columns' => [['Month', 'left'], ['Target', 'right'], ['Collected', 'right'], ['Achieved', 'right'], ['Target to date', 'right'], ['Collected to date', 'right'], ['Achieved to date', 'right'], ['Returns', 'right']],
            'foot' => ['Year', self::money($runT), self::money($runC), self::percent($runC, $runT), '', '', '', ''],
            'note' => $this->basisNote($f).' The trend always covers the whole year.',
        ]]];
    }

    private function status(array $f): array
    {
        $year = $f['year'];
        $month = $f['to'];
        $due = RevenueReturn::dueDate($year, $month);
        $centres = $this->centres($f);
        $returns = RevenueReturn::where('year', $year)->where('month', $month)->whereIn('revenue_centre_id', $centres->pluck('id'))
            ->with('submitter')->get()->keyBy('revenue_centre_id');

        $rows = [];
        $late = [];
        foreach ($centres as $c) {
            $r = $returns[$c->id] ?? null;
            $daysLate = $r ? $r->daysLate() : (now()->gt($due) ? (int) $due->startOfDay()->diffInDays(now()->startOfDay()) : 0);
            $lateText = $daysLate > 0 ? $daysLate.' day'.($daysLate === 1 ? '' : 's').($r?->status->isReceived() ? ' (sent late)' : '') : '';
            $rows[] = [
                $r ? ['text' => $c->name, 'url' => route('revenue.returns.show', $r), 'plain' => true] : $c->name,
                $r ? $r->status->shortLabel() : 'Not started', $r?->submitted_at?->format('j M Y') ?? '', $r?->submitter?->name ?? '',
                $r ? self::money($r->total_collected) : '', $lateText,
            ];
            if ($daysLate > 0 && (! $r || $r->status->isWithOffice())) {
                $late[] = [$c->name, $c->submitter()?->name ?? 'Vacant', $r ? $r->status->shortLabel() : 'Not started', $daysLate];
            }
        }
        $counts = collect(ReturnStatus::cases())->mapWithKeys(fn ($s) => [$s->shortLabel() => $returns->filter(fn ($r) => $r->status === $s)->count()]);

        return ['tables' => [
            [
                'title' => RevenueReturn::monthLabel($year, $month).': due '.$due->format('j M Y'), 'rows' => $rows,
                'columns' => [['Office', 'left'], ['Status', 'left'], ['Sent on', 'left'], ['Sent by', 'left'], ['Collected', 'right'], ['Late by', 'left']],
                'foot' => null,
                'note' => 'Not started '.($centres->count() - $returns->count()).' · '.$counts->map(fn ($n, $s) => $s.' '.$n)->join(' · '),
            ],
            [
                'title' => 'Late and not yet sent', 'rows' => $late,
                'columns' => [['Office', 'left'], ['Controller / Director', 'left'], ['Status', 'left'], ['Days late', 'right']],
                'foot' => null, 'note' => $late ? 'They are reminded each morning until it is sent.' : 'None.',
            ],
        ]];
    }

    /** @return Collection<int, RevenueCentre> */
    private function centres(array $f): Collection
    {
        return RevenueCentre::query()
            ->when($f['centres'] ?? null, fn ($q, $ids) => $q->whereIn('id', $ids))
            ->when(($f['centres'] ?? null) === [], fn ($q) => $q->whereRaw('1 = 0'))
            ->when($f['centre'] ?? null, fn ($q, $id) => $q->where('id', $id))
            ->with('unit.head', 'directorate.head')
            ->where(fn ($q) => $q->where('is_active', true)->orWhereHas('returns', fn ($r) => $r->where('year', $f['year'])))
            ->ordered()->get();
    }

    private function targetQuery(array $f)
    {
        return RevenueTarget::where('year', $f['year'])->whereBetween('month', [$f['from'], $f['to']])
            ->whereIn('revenue_centre_id', $this->centres($f)->pluck('id')->all() ?: [0]);
    }

    private function returnQuery(array $f)
    {
        $statuses = ($f['basis'] ?? 'accepted') === 'received'
            ? [ReturnStatus::Submitted->value, ReturnStatus::Verified->value, ReturnStatus::Accepted->value]
            : [ReturnStatus::Accepted->value];

        return RevenueReturn::where('year', $f['year'])->whereBetween('month', [$f['from'], $f['to']])->whereIn('status', $statuses)
            ->whereIn('revenue_centre_id', $this->centres($f)->pluck('id')->all() ?: [0]);
    }

    private function basisNote(array $f): string
    {
        return ($f['basis'] ?? 'accepted') === 'received'
            ? 'Collections include returns submitted or verified but not yet accepted by Revenue Accounting.'
            : 'Collections count only returns accepted by Revenue Accounting.';
    }

    public static function money(float|string|null $amount): string
    {
        return number_format((float) $amount, 2);
    }

    public static function percent(float $actual, float $target): string
    {
        return $target > 0 ? number_format($actual / $target * 100, 1).'%' : '—';
    }
}
