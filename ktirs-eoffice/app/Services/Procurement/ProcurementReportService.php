<?php

namespace App\Services\Procurement;

use App\Enums\AssetCondition;
use App\Enums\FixedAssetCategory;
use App\Enums\FixedAssetStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseRequestStatus;
use App\Models\FixedAsset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Services\Finance\BudgetService;
use App\Support\ProcurementAccess;

/**
 * Procurement reports, built as ['title', 'intro', 'tables' => [...]] for the screen and the CSV and
 * PDF exports. Filters: from, to (dates) and user (heads of department see their own requests and assets).
 */
class ProcurementReportService
{
    public const REPORTS = [
        'requests' => ['Purchase requests', 'Requests raised in the period by department: how many were approved, supplied from Store, ordered and completed, the sums, and how long approval took.'],
        'spend' => ['Spend by supplier', 'Orders and contracts issued in the period, by supplier and by department, with what has been delivered and what is still outstanding.'],
        'deliveries' => ['Late deliveries', 'Orders and contracts still outstanding today, with those past the date the supplier was given.'],
        'assets' => ['Fixed assets', 'The fixed-asset register today by category and by department, with condition and cost, and assets disposed of in the period.'],
    ];

    /** Reports a head of department may run, on their own department. */
    public const FOR_HEADS = ['requests', 'assets'];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'requests' => $this->requests($f),
            'spend' => $this->spend($f),
            'deliveries' => $this->deliveries($f),
            'assets' => $this->assets($f),
        };
    }

    private static function money(float $v): string
    {
        return number_format($v, 2);
    }

    private function requests(array $f): array
    {
        $requests = ProcurementAccess::scopeRequests(PurchaseRequest::query(), $f['user'])->with('directorate')
            ->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get();
        $approved = fn ($g) => $g->whereNotNull('approved_at');
        $rows = $requests->groupBy(fn ($r) => $r->directorate?->name ?? '—')->sortKeys()->map(fn ($g, $dept) => [
            $dept, $g->count(), self::money((float) $g->sum('estimated_total')), $approved($g)->count(), self::money((float) $approved($g)->sum('approved_amount')),
            $g->where('status', PurchaseRequestStatus::Rejected)->count(), $g->where('status', PurchaseRequestStatus::FromStore)->count(),
            $g->where('status', PurchaseRequestStatus::Ordered)->count(), $g->where('status', PurchaseRequestStatus::Completed)->count(),
            $g->filter(fn ($r) => $r->status->isOpen() && $r->status !== PurchaseRequestStatus::Ordered)->count(),
        ])->values()->all();
        $days = $requests->whereNotNull('approved_at')->map(fn ($r) => $r->created_at->diffInDays($r->approved_at));
        $waiting = $requests->filter(fn ($r) => in_array($r->status, [PurchaseRequestStatus::Recommendation, PurchaseRequestStatus::Approval, PurchaseRequestStatus::AwardReview], true))
            ->sortBy('created_at')->map(fn ($r) => [
                ['text' => $r->number, 'url' => route('procurement.requests.show', $r)], $r->title, $r->directorate?->name, $r->status->label(),
                self::money((float) $r->estimated_total), $r->updated_at->diffInDays(now()).' days',
            ])->values()->all();

        return ['tables' => [
            [
                'title' => 'By department', 'rows' => $rows,
                'columns' => [['Department', 'left'], ['Raised', 'right'], ['Estimated (₦)', 'right'], ['Approved', 'right'], ['Approved (₦)', 'right'], ['Not approved', 'right'],
                    ['From Store', 'right'], ['Ordered', 'right'], ['Completed', 'right'], ['Still open', 'right']],
                'foot' => ['Total', $requests->count(), self::money((float) $requests->sum('estimated_total')), $approved($requests)->count(), self::money((float) $approved($requests)->sum('approved_amount')),
                    $requests->where('status', PurchaseRequestStatus::Rejected)->count(), $requests->where('status', PurchaseRequestStatus::FromStore)->count(),
                    $requests->where('status', PurchaseRequestStatus::Ordered)->count(), $requests->where('status', PurchaseRequestStatus::Completed)->count(),
                    $requests->filter(fn ($r) => $r->status->isOpen() && $r->status !== PurchaseRequestStatus::Ordered)->count()],
                'note' => $days->isNotEmpty() ? 'From raising to approval took '.number_format($days->avg(), 1).' days on average (longest '.$days->max().').' : null,
            ],
            ['title' => 'Waiting for a decision', 'rows' => $waiting, 'columns' => [['Request', 'left'], ['Title', 'left'], ['Department', 'left'], ['Stage', 'left'], ['Sum (₦)', 'right'], ['Waiting', 'right']]],
        ]];
    }

    private function spend(array $f): array
    {
        $orders = PurchaseOrder::query()->with('supplier', 'request.directorate', 'lines')->where('status', '!=', PurchaseOrderStatus::Cancelled->value)
            ->whereBetween('issued_on', [$f['from'], $f['to']])->get();
        $delivered = fn ($g) => (float) $g->sum(fn ($o) => $o->lines->sum(fn ($l) => (float) $l->received_quantity * (float) $l->unit_price));
        $row = fn ($g, $name) => [$name, $g->count(), self::money((float) $g->sum('total')), self::money($delivered($g)), self::money((float) $g->sum('total') - $delivered($g)),
            $g->filter->isLate()->count()];
        $columns = [['Orders', 'right'], ['Value (₦)', 'right'], ['Delivered or done (₦)', 'right'], ['Outstanding (₦)', 'right'], ['Late', 'right']];
        $foot = $row($orders, 'Total');

        return ['tables' => [
            ['title' => 'By supplier', 'rows' => $orders->groupBy(fn ($o) => $o->supplier?->name ?? '—')->sortKeys()->map($row)->values()->all(),
                'columns' => [['Supplier', 'left'], ...$columns], 'foot' => $foot],
            ['title' => 'By department', 'rows' => $orders->groupBy(fn ($o) => $o->request?->directorate?->name ?? '—')->sortKeys()->map($row)->values()->all(),
                'columns' => [['Department', 'left'], ...$columns], 'foot' => $foot],
        ]];
    }

    private function deliveries(array $f): array
    {
        $orders = PurchaseOrder::query()->outstanding()->with('supplier', 'request.directorate')->orderBy('due_on')->get();
        $rows = $orders->map(fn ($o) => [
            ['text' => $o->number, 'url' => route('procurement.orders.show', $o)], $o->supplier?->name, $o->request?->title, $o->request?->directorate?->name,
            $o->due_on->format('j M Y'), $o->isLate() ? $o->due_on->diffInDays(today()).' days late' : 'Due in '.today()->diffInDays($o->due_on).' days',
            $o->status->label(), self::money((float) $o->total),
        ])->values()->all();

        return ['tables' => [[
            'title' => 'Outstanding orders and contracts', 'rows' => $rows,
            'columns' => [['Order', 'left'], ['Supplier', 'left'], ['For', 'left'], ['Department', 'left'], ['Due', 'left'], ['', 'left'], ['Status', 'left'], ['Value (₦)', 'right']],
            'note' => $orders->filter->isLate()->count().' of '.$orders->count().' past the date given, worth '.BudgetService::naira($orders->filter->isLate()->sum('total')).'.',
        ]]];
    }

    private function assets(array $f): array
    {
        $assets = ProcurementAccess::scopeAssets(FixedAsset::query(), $f['user'])->with('directorate')->get();
        $held = $assets->where('status', '!=', FixedAssetStatus::Disposed);
        $row = fn ($g, $name) => [$name, $g->count(), self::money((float) $g->sum('cost')),
            ...array_map(fn ($c) => $g->where('condition', $c)->count(), AssetCondition::cases()),
            $g->where('status', FixedAssetStatus::UnderRepair)->count(), $g->where('status', FixedAssetStatus::DisposalRequested)->count()];
        $columns = [['Assets', 'right'], ['Cost (₦)', 'right'], ...array_map(fn ($c) => [$c->label(), 'right'], AssetCondition::cases()), ['Under repair', 'right'], ['For disposal', 'right']];
        $disposed = $assets->where('status', FixedAssetStatus::Disposed)->filter(fn ($a) => $a->disposed_on && $a->disposed_on->between($f['from'], $f['to']))
            ->sortBy('disposed_on')->map(fn ($a) => [
                ['text' => $a->tag, 'url' => route('procurement.assets.show', $a)], $a->name, $a->disposed_on->format('j M Y'), $a->disposal_method?->label(),
                self::money((float) $a->cost), $a->disposal_value !== null ? self::money((float) $a->disposal_value) : '—',
            ])->values()->all();

        return ['tables' => [
            ['title' => 'Held, by category', 'rows' => collect(FixedAssetCategory::cases())->map(fn ($c) => $row($held->where('category', $c), $c->shortLabel()))
                ->filter(fn ($r) => $r[1] > 0)->values()->all(), 'columns' => [['Category', 'left'], ...$columns], 'foot' => $row($held, 'Total')],
            ['title' => 'Held, by department', 'rows' => $held->groupBy(fn ($a) => $a->directorate?->name ?? 'Not assigned to a department')->sortKeys()->map($row)->values()->all(),
                'columns' => [['Department', 'left'], ...$columns]],
            ['title' => 'Disposed of in the period', 'rows' => $disposed,
                'columns' => [['Tag', 'left'], ['Asset', 'left'], ['Date', 'left'], ['How', 'left'], ['Cost (₦)', 'right'], ['Realised (₦)', 'right']]],
        ]];
    }
}
