<?php

namespace App\Services\TaxAdmin;

use App\Enums\ObjectionStatus;
use App\Enums\RefundStatus;
use App\Enums\TccStatus;
use App\Models\Assessment;
use App\Models\Objection;
use App\Models\Refund;
use App\Models\RevenueCentre;
use App\Models\Setting;
use App\Models\TaxCollection;
use App\Models\TaxHead;
use App\Models\Taxpayer;
use App\Models\TccApplication;
use App\Services\Revenue\RevenueReportService;

/**
 * Tax administration reports, built as ['title', 'intro', 'tables' => [...]] for the screen and the
 * CSV and PDF exports. Filters: from, to (dates) and ids (offices in view, null = all).
 */
class TaxAdminReportService
{
    public const REPORTS = [
        'assessments' => ['Assessments and collection', 'Assessments issued in the period by tax, what has been paid against them, and the age of what is still owed on every standing assessment.'],
        'tcc' => ['Tax clearance certificates', 'Applications received in the period by office, how they were decided and how long it took, the files being processed and who has them, and the certificates issued (on the TCC platform).'],
        'top' => ['Top taxpayers', 'The 50 largest payers in the period by receipts, with their share of all receipts in view.'],
        'objections' => ['Objections and refunds', 'Objections to assessments and refund claims received in the period, and where they stand.'],
    ];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'assessments' => $this->assessments($f),
            'tcc' => $this->tcc($f),
            'top' => $this->top($f),
            'objections' => $this->objections($f),
        };
    }

    private function scope($query, array $f, string $col = 'revenue_centre_id')
    {
        return $query->when($f['ids'] !== null, fn ($q) => $q->whereIn($col, $f['ids'] ?: [0]));
    }

    private static function money($v): string
    {
        return RevenueReportService::money($v);
    }

    private function assessments(array $f): array
    {
        $issued = $this->scope(Assessment::query(), $f)->whereBetween('issued_on', [$f['from'], $f['to']])
            ->withSum('collections as paid_total', 'amount')->with('taxHead')->get();
        $rows = $issued->groupBy('tax_head_id')->map(function ($set) {
            $amount = (float) $set->sum('amount');
            $paid = (float) $set->sum(fn ($a) => min((float) $a->paid_total, (float) $a->amount));

            return [
                $set->first()->taxHead->name, $set->count(), self::money($amount), self::money($paid), RevenueReportService::percent($paid, $amount),
                self::money($set->sum(fn ($a) => $a->balance())), $set->filter(fn ($a) => $a->status->value === 'withdrawn' || $a->status->value === 'revised')->count(),
            ];
        })->values()->all();
        $amount = (float) $issued->sum('amount');
        $paid = (float) $issued->sum(fn ($a) => min((float) $a->paid_total, (float) $a->amount));

        $buckets = ['Not yet due' => 0.0, '1–30 days overdue' => 0.0, '31–90 days' => 0.0, '91–180 days' => 0.0, 'Over 180 days' => 0.0];
        $counts = array_fill_keys(array_keys($buckets), 0);
        $standing = $this->scope(Assessment::standing(), $f)->withSum('collections as paid_total', 'amount')->get(['id', 'amount', 'status', 'due_on', 'revenue_centre_id']);
        foreach ($standing as $a) {
            $bal = $a->balance();
            if ($bal <= 0) {
                continue;
            }
            $days = $a->due_on ? (int) $a->due_on->diffInDays(today(), false) : 0;
            $key = match (true) {
                $days <= 0 => 'Not yet due', $days <= 30 => '1–30 days overdue', $days <= 90 => '31–90 days', $days <= 180 => '91–180 days', default => 'Over 180 days',
            };
            $buckets[$key] += $bal;
            $counts[$key]++;
        }
        $owed = array_sum($buckets);

        return ['tables' => [
            ['title' => 'Issued in the period, by tax', 'rows' => $rows,
                'columns' => [['Tax', 'left'], ['Assessments', 'right'], ['Assessed', 'right'], ['Paid', 'right'], ['Collected', 'right'], ['Still owed', 'right'], ['Withdrawn or revised', 'right']],
                'foot' => $rows ? ['Total', $issued->count(), self::money($amount), self::money($paid), RevenueReportService::percent($paid, $amount), self::money($issued->sum(fn ($a) => $a->balance())), ''] : null,
                'note' => 'Paid counts receipts linked to each assessment. A revised assessment appears again as the revision when issued in the period.'],
            ['title' => 'Age of what is owed (all standing assessments, as at today)', 'rows' => collect($buckets)->map(fn ($v, $k) => [$k, $counts[$k], self::money($v), $owed > 0 ? number_format($v / $owed * 100, 1).'%' : '—'])->values()->all(),
                'columns' => [['Age', 'left'], ['Assessments', 'right'], ['Owed', 'right'], ['Share', 'right']],
                'foot' => ['Total', array_sum($counts), self::money($owed), $owed > 0 ? '100%' : '—'], 'note' => null],
        ]];
    }

    private function tcc(array $f): array
    {
        $apps = $this->scope(TccApplication::query(), $f)->whereBetween('received_on', [$f['from'], $f['to']])->with('office', 'taxpayer')->get();
        $offices = RevenueCentre::whereIn('id', $apps->pluck('revenue_centre_id')->unique())->ordered()->get();
        $days = fn ($set) => ($d = $set->filter(fn ($a) => $a->decided_at))->isEmpty() ? '—' : number_format($d->avg(fn ($a) => $a->received_on->diffInDays($a->decided_at->startOfDay())), 1);
        $line = fn ($label, $set) => [
            $label, $set->count(), $set->filter(fn ($a) => $a->approved_at)->count(), $set->where('status', TccStatus::Issued)->count(), $set->where('status', TccStatus::Refused)->count(),
            $set->filter(fn ($a) => $a->status->isOpen())->count(), $set->filter(fn ($a) => $a->isOverdue())->count(), $days($set),
        ];
        $rows = $offices->map(fn ($o) => $line($o->name, $apps->where('revenue_centre_id', $o->id)))->all();
        $open = $this->scope(TccApplication::open(), $f)->with('taxpayer', 'office', 'holder')->withCount('adjustments')->orderBy('received_on')->get();
        $issued = $this->scope(TccApplication::query(), $f)->where('status', TccStatus::Issued->value)->whereBetween('issued_on', [$f['from'], $f['to']])
            ->with('taxpayer', 'office')->orderBy('issued_on')->get();

        return ['tables' => [
            ['title' => 'Applications received', 'rows' => $rows,
                'columns' => [['Office', 'left'], ['Received', 'right'], ['Approved', 'right'], ['Issued', 'right'], ['Refused', 'right'], ['Being processed', 'right'], ['Overdue', 'right'], ['Average days to decide', 'right']],
                'foot' => $rows ? $line('Total', $apps) : null, 'note' => 'Overdue: not decided within '.((int) Setting::get('tcc_days', 14)).' days of receipt. Issued: the number of the certificate issued on the TCC platform is recorded.'],
            ['title' => 'Files being processed now, and who has them', 'rows' => $open->map(fn ($a) => [
                ['text' => $a->number, 'url' => route('tax-admin.tcc.show', $a)], $a->taxpayer->name, $a->office->name, $a->status->label(), $a->holder?->name ?? '—',
                $a->held_since?->format('j M Y') ?? '—', $a->dueOn()->format('j M Y').($a->isOverdue() ? ' (overdue)' : ''), $a->adjustments_count,
            ])->all(), 'columns' => [['Application', 'left'], ['Taxpayer', 'left'], ['Office', 'left'], ['Stage', 'left'], ['With', 'left'], ['Since', 'left'], ['Due', 'left'], ['Adjustments', 'right']], 'foot' => null, 'note' => null],
            ['title' => 'Certificates issued in the period', 'rows' => $issued->map(fn ($a) => [
                ['text' => $a->tcc_number, 'url' => route('tax-admin.tcc.show', $a)], $a->taxpayer->name, $a->taxpayer->tin ?? '—', $a->office->name, $a->issued_on->format('j M Y'), $a->expires_on->format('j M Y'),
            ])->all(), 'columns' => [['Certificate', 'left'], ['Taxpayer', 'left'], ['TIN', 'left'], ['Office', 'left'], ['Issued', 'left'], ['Valid to', 'left']], 'foot' => null, 'note' => null],
        ]];
    }

    private function top(array $f): array
    {
        $rows = $this->scope(TaxCollection::query()->toBase(), $f)->whereBetween('paid_on', [$f['from'], $f['to']])
            ->selectRaw("taxpayer_id, coalesce(tin, '') as tin, payer_name, count(*) as n, sum(amount) as total")->groupBy('taxpayer_id', 'tin', 'payer_name')->get();
        $all = (float) $rows->sum('total');
        $names = Taxpayer::whereIn('id', $rows->pluck('taxpayer_id')->filter()->unique())->get(['id', 'name', 'tin'])->keyBy('id');
        $grouped = $rows->groupBy(fn ($r) => $r->taxpayer_id ? 'id:'.$r->taxpayer_id : ($r->tin !== '' ? 'tin:'.mb_strtoupper($r->tin) : 'name:'.mb_strtolower(trim($r->payer_name))))
            ->map(function ($set) use ($names) {
                $first = $set->first();
                $tp = $first->taxpayer_id ? $names[$first->taxpayer_id] ?? null : null;

                return ['name' => $tp?->name ?? $first->payer_name, 'tin' => $tp?->tin ?? ($first->tin ?: null), 'id' => $tp?->id, 'n' => (int) $set->sum('n'), 'total' => (float) $set->sum('total')];
            })->sortByDesc('total')->take(50)->values();
        $table = $grouped->map(fn ($r, $i) => [
            $i + 1, $r['id'] ? ['text' => $r['name'], 'url' => route('tax-admin.taxpayers.show', $r['id'])] : $r['name'], $r['tin'] ?? '—',
            number_format($r['n']), self::money($r['total']), $all > 0 ? number_format($r['total'] / $all * 100, 1).'%' : '—',
        ])->all();

        return ['tables' => [[
            'title' => 'Largest payers', 'rows' => $table, 'columns' => [['Rank', 'right'], ['Taxpayer', 'left'], ['TIN', 'left'], ['Receipts', 'right'], ['Paid', 'right'], ['Share', 'right']],
            'foot' => $table ? ['', 'Top '.count($table), '', number_format($grouped->sum('n')), self::money($grouped->sum('total')), $all > 0 ? number_format($grouped->sum('total') / $all * 100, 1).'%' : '—'] : null,
            'note' => 'Receipts are grouped by the taxpayer on the register, else by TIN, else by the payer\'s name. All receipts in view: ₦'.number_format($all, 2).'.',
        ]]];
    }

    private function objections(array $f): array
    {
        $objections = Objection::with('assessment')->whereBetween('received_on', [$f['from'], $f['to']])
            ->when($f['ids'] !== null, fn ($q) => $q->whereHas('assessment', fn ($a) => $a->whereIn('revenue_centre_id', $f['ids'] ?: [0])))->get();
        $oRows = collect(ObjectionStatus::cases())->map(fn ($s) => [
            $s->label(), ($set = $objections->where('status', $s))->count(), self::money($set->sum(fn ($o) => (float) $o->assessment->amount)),
            self::money($set->sum('amount_disputed')), $set->where('late', true)->count(),
        ])->filter(fn ($r) => $r[1] > 0)->values()->all();
        $refunds = $this->scope(Refund::query(), $f)->whereBetween('received_on', [$f['from'], $f['to']])->get();
        $rRows = collect(RefundStatus::cases())->map(fn ($s) => [
            $s->label(), ($set = $refunds->where('status', $s))->count(), self::money($set->sum('amount_claimed')), self::money($set->sum('amount_approved')),
        ])->filter(fn ($r) => $r[1] > 0)->values()->all();
        $heads = TaxHead::pluck('name', 'id');

        return ['tables' => [
            ['title' => 'Objections received', 'rows' => $oRows, 'columns' => [['Status', 'left'], ['Objections', 'right'], ['Assessed', 'right'], ['Disputed', 'right'], ['Received late', 'right']],
                'foot' => $oRows ? ['Total', $objections->count(), self::money($objections->sum(fn ($o) => (float) $o->assessment->amount)), self::money($objections->sum('amount_disputed')), $objections->where('late', true)->count()] : null, 'note' => null],
            ['title' => 'Refund claims received', 'rows' => $rRows, 'columns' => [['Status', 'left'], ['Claims', 'right'], ['Claimed', 'right'], ['Recommended or approved', 'right']],
                'foot' => $rRows ? ['Total', $refunds->count(), self::money($refunds->sum('amount_claimed')), self::money($refunds->sum('amount_approved'))] : null,
                'note' => $refunds->isEmpty() ? null : 'By tax: '.$refunds->groupBy('tax_head_id')->map(fn ($s, $id) => ($heads[$id] ?? '—').' '.$s->count())->join(', ').'.'],
        ]];
    }
}
