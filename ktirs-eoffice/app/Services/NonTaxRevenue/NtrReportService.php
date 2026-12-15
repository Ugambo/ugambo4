<?php

namespace App\Services\NonTaxRevenue;

use App\Enums\NtrReturnStatus;
use App\Models\NtrFollowUp;
use App\Models\NtrMda;
use App\Models\NtrReturn;
use App\Services\Revenue\RevenueReportService;
use Carbon\CarbonImmutable;

/** Non-Tax Revenue's reports: what the MDAs collected and paid in, returns outstanding, and the follow-up log. */
class NtrReportService
{
    public const REPORTS = [
        'remittances' => ['Collections by MDA', 'For each MDA, its returns for the periods in the dates: collected, paid in and not paid in.'],
        'outstanding' => ['Returns outstanding', 'MDAs whose returns were due by the end date and have not come, with their last follow-up.'],
        'follow-ups' => ['Follow-up log', 'Letters, reminders, visits and calls in the dates, and whether the next step is done.'],
    ];

    public function build(string $report, array $f): array
    {
        return ['title' => self::REPORTS[$report][0], 'intro' => self::REPORTS[$report][1]] + match ($report) {
            'remittances' => $this->remittances($f),
            'outstanding' => $this->outstanding($f),
            'follow-ups' => $this->followUps($f),
        };
    }

    private function remittances(array $f): array
    {
        [$from, $to] = [CarbonImmutable::parse($f['from'])->startOfMonth(), CarbonImmutable::parse($f['to'])->startOfMonth()];
        $returns = NtrReturn::with('mda')->whereRaw('(year * 100 + month) between ? and ?', [$from->year * 100 + $from->month, $to->year * 100 + $to->month])->get();
        $rows = $returns->groupBy('ntr_mda_id')->map(function ($list) {
            $accepted = $list->where('status', NtrReturnStatus::Accepted);

            return [$list->first()->mda->name, (string) $list->count(), (string) $accepted->count(), RevenueReportService::money($accepted->sum('collected')),
                RevenueReportService::money($accepted->sum('remitted')), RevenueReportService::money($accepted->sum('collected') - $accepted->sum('remitted')),
                (string) $list->filter->wasLate()->count()];
        })->sortBy(0)->values()->all();
        $acc = $returns->where('status', NtrReturnStatus::Accepted);

        return ['tables' => [[
            'title' => 'MDAs', 'rows' => $rows,
            'columns' => [['MDA', 'left'], ['Returns', 'right'], ['Accepted', 'right'], ['Collected', 'right'], ['Paid in', 'right'], ['Not paid in', 'right'], ['Came late', 'right']],
            'foot' => $rows ? ['Total', (string) $returns->count(), (string) $acc->count(), RevenueReportService::money($acc->sum('collected')), RevenueReportService::money($acc->sum('remitted')), RevenueReportService::money($acc->sum('collected') - $acc->sum('remitted')), (string) $returns->filter->wasLate()->count()] : null,
            'note' => 'Sums count only accepted returns. Periods are by the month a return covers.',
        ]]];
    }

    private function outstanding(array $f): array
    {
        $asOf = CarbonImmutable::parse($f['to']);
        $rows = NtrMda::active()->with('returns', 'deskOfficer', 'followUps')->orderBy('name')->get()
            ->map(fn (NtrMda $m) => [$m, $m->outstandingPeriods($asOf)])->filter(fn ($x) => $x[1] !== [])
            ->map(fn ($x) => [
                ['text' => $x[0]->name, 'url' => route('ntr.mdas.show', $x[0]), 'plain' => true], (string) count($x[1]),
                implode(', ', array_map(fn ($p) => $x[0]->periodLabel($p[0], $p[1]), array_slice($x[1], 0, 6))).(count($x[1]) > 6 ? ' …' : ''),
                $x[0]->returns->first()?->periodLabel() ?? 'None', $x[0]->followUps->first() ? $x[0]->followUps->first()->kind->label().', '.$x[0]->followUps->first()->happened_on->format('j M Y') : 'None',
                $x[0]->deskOfficer?->name ?? '—',
            ])->values()->all();

        return ['tables' => [[
            'title' => 'MDAs behind', 'rows' => $rows,
            'columns' => [['MDA', 'left'], ['Outstanding', 'right'], ['Periods', 'left'], ['Last return', 'left'], ['Last follow-up', 'left'], ['Desk officer', 'left']],
            'foot' => null, 'note' => 'As at '.$asOf->format('j M Y').'. A return is outstanding once its due day has passed.',
        ]]];
    }

    private function followUps(array $f): array
    {
        $rows = NtrFollowUp::with('mda', 'user')->whereBetween('happened_on', [$f['from'], $f['to']])->orderBy('happened_on')->orderBy('id')->get()
            ->map(fn (NtrFollowUp $x) => [$x->happened_on->format('j M Y'), $x->mda->name, $x->kind->label(), $x->number ? $x->number.': '.$x->subject : $x->subject,
                $x->follow_up_on?->format('j M Y') ?? '', $x->done_at ? 'Done '.$x->done_at->format('j M') : ($x->follow_up_on ? ($x->isDue() ? 'Due' : 'Waiting') : ''), $x->user?->name])->all();

        return ['tables' => [[
            'title' => 'Follow-ups', 'rows' => $rows,
            'columns' => [['Date', 'left'], ['MDA', 'left'], ['How', 'left'], ['Subject', 'left'], ['Next step by', 'left'], ['', 'left'], ['By', 'left']],
            'foot' => null, 'note' => null,
        ]]];
    }
}
