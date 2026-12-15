<?php

namespace App\Services\Stores;

use App\Enums\DocumentType;
use App\Enums\StockCategory;
use App\Enums\StockVoucherKind;
use App\Enums\StockVoucherStatus;
use App\Enums\StoreRequisitionStatus;
use App\Models\Document;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockVoucher;
use App\Models\Store;
use App\Support\WorkingDays;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Stores reports, each built as ['title', 'intro', 'tables' => [...]] for the screen and for
 * the CSV and PDF exports. Filters: from, to (Carbon), store (id), category.
 */
class StoreReportService
{
    public const REPORTS = [
        'position' => ['Stock position and value', 'What each store holds now, at weighted average cost, with items at or below their reorder level marked.'],
        'reorder' => ['Items to reorder', 'Items at or below their reorder level, with recent usage to guide how much to order.'],
        'consumption' => ['Issues by department', 'What the store issued in the period, to which department, and its value.'],
        'receipts' => ['Receipts from suppliers', 'Goods received in the period, by supplier and voucher.'],
        'reconciliation' => ['Stock reconciliation', 'For each item: opening balance, received, issued, adjusted, transferred and closing balance in the period.'],
        'requisitions' => ['Requisitions and service', 'Approved requisitions still open, and how quickly and fully the store met them.'],
    ];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'position' => $this->position($f),
            'reorder' => $this->reorder($f),
            'consumption' => $this->consumption($f),
            'receipts' => $this->receipts($f),
            'reconciliation' => $this->reconciliation($f),
            'requisitions' => $this->requisitions($f),
        };
    }

    private function position(array $f): array
    {
        $levels = StockLevel::with(['item', 'store'])
            ->when($f['store'] ?? null, fn ($q, $s) => $q->where('store_id', $s))
            ->whereHas('item', fn ($i) => $i->where('is_active', true)->when($f['category'] ?? null, fn ($c, $cat) => $c->where('category', $cat)))
            ->get()->sortBy(fn ($l) => [$l->store->name, $l->item->code]);

        $rows = $levels->map(fn (StockLevel $l) => [
            $l->store->code, ['text' => $l->item->code, 'url' => route('stores.items.show', $l->item)], $l->item->name, $l->item->category->label(), $l->item->unit,
            StoreService::qty($l->quantity), self::money($l->average_cost), self::money($l->value()), StoreService::qty($l->item->reorder_level),
            (float) $l->quantity <= 0 ? 'Out of stock' : ((float) $l->item->reorder_level > 0 && (float) $l->quantity <= (float) $l->item->reorder_level ? 'Reorder' : ''),
        ])->values()->all();

        $byStore = $levels->groupBy('store_id')->map(fn ($g) => [$g->first()->store->name, $g->where('quantity', '>', 0)->count(), self::money($g->sum(fn ($l) => $l->value()))])->values()->all();

        return ['tables' => [
            [
                'title' => 'By store', 'columns' => [['Store', 'left'], ['Items in stock', 'right'], ['Value', 'right']],
                'rows' => $byStore, 'foot' => $byStore ? ['Total', $levels->where('quantity', '>', 0)->count(), self::money($levels->sum(fn ($l) => $l->value()))] : null,
            ],
            [
                'title' => 'Items', 'rows' => $rows,
                'columns' => [['Store', 'left'], ['Code', 'left'], ['Item', 'left'], ['Category', 'left'], ['Unit', 'left'], ['Quantity', 'right'],
                    ['Average cost', 'right'], ['Value', 'right'], ['Reorder level', 'right'], ['', 'left']],
                'foot' => null, 'note' => 'Value = quantity × weighted average cost of what was received. The position is as at now; the period does not apply.',
            ],
        ]];
    }

    private function reorder(array $f): array
    {
        $since = now()->subDays(90);
        $used = StockMovement::where('moved_at', '>=', $since)->where('change', '<', 0)
            ->whereHas('voucher', fn ($v) => $v->where('kind', StockVoucherKind::Issue->value))
            ->groupBy('store_id', 'stock_item_id')->selectRaw('store_id, stock_item_id, -sum(stock_movements.change) as q')->get()
            ->keyBy(fn ($r) => $r->store_id.'-'.$r->stock_item_id);

        $low = StockLevel::low()->with(['item', 'store'])->when($f['store'] ?? null, fn ($q, $s) => $q->where('store_id', $s))
            ->whereHas('item', fn ($i) => $i->when($f['category'] ?? null, fn ($c, $cat) => $c->where('category', $cat)))
            ->get()->sortBy(fn ($l) => [$l->store->name, $l->item->code]);

        $rows = $low->map(function (StockLevel $l) use ($used) {
            $monthly = (float) ($used[$l->store_id.'-'.$l->stock_item_id]->q ?? 0) / 3;
            $reorder = (float) $l->item->reorder_level;

            return [
                $l->store->code, ['text' => $l->item->code, 'url' => route('stores.items.show', $l->item)], $l->item->name, $l->item->unit,
                StoreService::qty($l->quantity), StoreService::qty($reorder), StoreService::qty(round($monthly, 1)),
                $monthly > 0 ? number_format((float) $l->quantity / $monthly, 1) : '—',
                StoreService::qty(max(0, ceil(max($reorder * 2, $monthly * 3) - (float) $l->quantity))),
            ];
        })->values()->all();

        return ['tables' => [[
            'title' => 'At or below the reorder level', 'rows' => $rows, 'foot' => null,
            'columns' => [['Store', 'left'], ['Code', 'left'], ['Item', 'left'], ['Unit', 'left'], ['In stock', 'right'], ['Reorder level', 'right'],
                ['Used per month', 'right'], ['Months left', 'right'], ['Suggested order', 'right']],
            'note' => 'Usage is the average of the last 90 days of issues. Suggested order brings stock up to three months of usage, or twice the reorder level, whichever is more. Raise the order through the usual procurement process.',
        ]]];
    }

    private function consumption(array $f): array
    {
        $lines = DB::table('stock_voucher_lines as l')->join('stock_vouchers as v', 'v.id', '=', 'l.stock_voucher_id')
            ->join('stock_items as i', 'i.id', '=', 'l.stock_item_id')->leftJoin('directorates as d', 'd.id', '=', 'v.directorate_id')
            ->where('v.kind', StockVoucherKind::Issue->value)->where('v.status', StockVoucherStatus::Posted->value)
            ->whereBetween('v.occurred_at', [$f['from'], $f['to']])
            ->when($f['store'] ?? null, fn ($q, $s) => $q->where('v.store_id', $s))
            ->when($f['category'] ?? null, fn ($q, $c) => $q->where('i.category', $c))
            ->get(['v.id as voucher', 'v.directorate_id', 'd.name as directorate', 'i.id as item_id', 'i.code', 'i.name', 'i.unit', 'l.quantity', 'l.unit_cost']);

        $byDir = $lines->groupBy(fn ($l) => $l->directorate ?? 'Office of the EC / no department')->map(fn ($g, $name) => [
            $name, $g->pluck('voucher')->unique()->count(), $g->count(), self::money($g->sum(fn ($l) => $l->quantity * $l->unit_cost)),
        ])->sortBy(0)->values()->all();

        $byItem = $lines->groupBy('item_id')->map(function ($g) {
            $top = $g->groupBy(fn ($l) => $l->directorate ?? 'EC office')->map(fn ($x) => $x->sum('quantity'))->sortDesc();

            return [$g->first()->code, $g->first()->name, $g->first()->unit, StoreService::qty($g->sum('quantity')),
                self::money($g->sum(fn ($l) => $l->quantity * $l->unit_cost)), $top->keys()->first()];
        })->sortByDesc(fn ($r) => (float) str_replace(',', '', $r[4]))->values()->all();

        $total = self::money($lines->sum(fn ($l) => $l->quantity * $l->unit_cost));

        return ['tables' => [
            [
                'title' => 'By department', 'rows' => $byDir,
                'columns' => [['Department', 'left'], ['Issue vouchers', 'right'], ['Lines', 'right'], ['Value', 'right']],
                'foot' => $byDir ? ['Total', $lines->pluck('voucher')->unique()->count(), $lines->count(), $total] : null,
            ],
            [
                'title' => 'By item', 'rows' => $byItem,
                'columns' => [['Code', 'left'], ['Item', 'left'], ['Unit', 'left'], ['Quantity issued', 'right'], ['Value', 'right'], ['Used most by', 'left']],
                'foot' => $byItem ? ['Total', '', '', '', $total, ''] : null, 'note' => 'Valued at the weighted average cost on the day of issue.',
            ],
        ]];
    }

    private function receipts(array $f): array
    {
        $vouchers = StockVoucher::where('kind', StockVoucherKind::Receipt->value)->where('status', StockVoucherStatus::Posted->value)
            ->whereBetween('occurred_at', [$f['from'], $f['to']])
            ->when($f['store'] ?? null, fn ($q, $s) => $q->where('store_id', $s))
            ->when($f['category'] ?? null, fn ($q, $c) => $q->whereHas('lines.item', fn ($i) => $i->where('category', $c)))
            ->with(['store', 'lines'])->orderBy('occurred_at')->get();

        $rows = $vouchers->map(fn (StockVoucher $v) => [
            $v->occurred_at->format('j M Y'), ['text' => $v->number, 'url' => route('stores.vouchers.show', $v)], $v->supplier, $v->supplier_reference ?: '—',
            $v->order_reference ?: '—', $v->store->code, $v->lines->count(), self::money($v->total_value),
        ])->all();
        $bySupplier = $vouchers->groupBy(fn ($v) => trim((string) $v->supplier) ?: 'Not recorded')->map(fn ($g, $s) => [$s, $g->count(), self::money($g->sum('total_value'))])
            ->sortByDesc(fn ($r) => $r[1])->values()->all();

        return ['tables' => [
            [
                'title' => 'By supplier', 'rows' => $bySupplier, 'columns' => [['Supplier', 'left'], ['Deliveries', 'right'], ['Value', 'right']],
                'foot' => $bySupplier ? ['Total', $vouchers->count(), self::money($vouchers->sum('total_value'))] : null,
            ],
            [
                'title' => 'Receipt vouchers', 'rows' => $rows,
                'columns' => [['Date', 'left'], ['Voucher', 'left'], ['Supplier', 'left'], ['Delivery note / invoice', 'left'], ['LPO / contract', 'left'], ['Store', 'left'], ['Lines', 'right'], ['Value', 'right']],
                'foot' => $rows ? ['Total', '', '', '', '', '', '', self::money($vouchers->sum('total_value'))] : null,
            ],
        ]];
    }

    private function reconciliation(array $f): array
    {
        $base = fn () => StockMovement::query()->join('stock_vouchers', 'stock_vouchers.id', '=', 'stock_movements.stock_voucher_id')
            ->join('stock_items', 'stock_items.id', '=', 'stock_movements.stock_item_id')
            ->when($f['store'] ?? null, fn ($q, $s) => $q->where('stock_movements.store_id', $s))
            ->when($f['category'] ?? null, fn ($q, $c) => $q->where('stock_items.category', $c));

        $opening = $base()->where('stock_movements.moved_at', '<', $f['from'])
            ->groupBy('stock_movements.store_id', 'stock_movements.stock_item_id')
            ->selectRaw('stock_movements.store_id, stock_movements.stock_item_id, sum(stock_movements.change) as q')->get()
            ->keyBy(fn ($r) => $r->store_id.'-'.$r->stock_item_id);
        $inPeriod = $base()->whereBetween('stock_movements.moved_at', [$f['from'], $f['to']])
            ->groupBy('stock_movements.store_id', 'stock_movements.stock_item_id', 'stock_vouchers.kind')
            ->selectRaw('stock_movements.store_id, stock_movements.stock_item_id, stock_vouchers.kind, sum(case when stock_movements.change > 0 then stock_movements.change else 0 end) as plus, sum(case when stock_movements.change < 0 then -stock_movements.change else 0 end) as minus')
            ->get()->groupBy(fn ($r) => $r->store_id.'-'.$r->stock_item_id);

        $keys = $opening->keys()->merge($inPeriod->keys())->unique();
        $items = StockItem::whereIn('id', $keys->map(fn ($k) => (int) explode('-', $k)[1]))->get()->keyBy('id');
        $stores = Store::whereIn('id', $keys->map(fn ($k) => (int) explode('-', $k)[0]))->get()->keyBy('id');

        $rows = [];
        foreach ($keys->sort() as $key) {
            [$storeId, $itemId] = array_map('intval', explode('-', $key));
            $k = ($inPeriod[$key] ?? collect())->keyBy('kind');
            $sum = fn (array $kinds, string $col) => collect($kinds)->sum(fn ($kind) => (float) ($k[$kind->value]->$col ?? 0));
            $open = (float) ($opening[$key]->q ?? 0);
            $received = $sum([StockVoucherKind::Receipt, StockVoucherKind::Opening, StockVoucherKind::Return], 'plus');
            $issued = $sum([StockVoucherKind::Issue], 'minus');
            $adjusted = $sum([StockVoucherKind::Adjustment, StockVoucherKind::Count], 'plus') - $sum([StockVoucherKind::Adjustment, StockVoucherKind::Count], 'minus');
            $transfer = $sum([StockVoucherKind::Transfer], 'plus') - $sum([StockVoucherKind::Transfer], 'minus');
            $close = $open + $received - $issued + $adjusted + $transfer;
            $item = $items[$itemId];
            $rows[] = [$stores[$storeId]->code, ['text' => $item->code, 'url' => route('stores.items.bin-card', ['item' => $item, 'store' => $storeId])], $item->name, $item->unit,
                StoreService::qty($open), StoreService::qty($received), StoreService::qty($issued), self::signed($adjusted), self::signed($transfer), StoreService::qty($close)];
        }

        return ['tables' => [[
            'title' => 'Movement of each item', 'rows' => $rows, 'foot' => null,
            'columns' => [['Store', 'left'], ['Code', 'left'], ['Item', 'left'], ['Unit', 'left'], ['Opening', 'right'], ['Received', 'right'],
                ['Issued', 'right'], ['Adjusted', 'right'], ['Transfers', 'right'], ['Closing', 'right']],
            'note' => 'Received includes opening balances entered and returns to store. Adjusted includes approved count differences and write-offs. Open an item code for its bin card.',
        ]]];
    }

    private function requisitions(array $f): array
    {
        $open = Document::where('type', DocumentType::StoreRequisition->value)
            ->whereIn('store_status', [StoreRequisitionStatus::Awaiting->value, StoreRequisitionStatus::PartIssued->value])
            ->when($f['store'] ?? null, fn ($q, $s) => $q->where('store_id', $s))
            ->with(['creator', 'directorate', 'store'])->orderBy('approved_at')->get();

        $openRows = $open->map(fn (Document $d) => [
            ['text' => $d->reference, 'url' => route('stores.requisitions.issue', $d)], $d->subject, $d->directorate?->abbreviation ?? 'EC', $d->store?->code ?? '—',
            $d->store_status->label(), $d->approved_at?->format('j M Y') ?? '—', $d->approved_at ? number_format(WorkingDays::elapsed($d->approved_at, now()), 1) : '—',
        ])->all();

        $done = Document::where('type', DocumentType::StoreRequisition->value)->whereNotNull('store_status')
            ->whereBetween('approved_at', [$f['from'], $f['to']])
            ->when($f['store'] ?? null, fn ($q, $s) => $q->where('store_id', $s))
            ->with(['items', 'storeIssues.lines', 'store'])->get();

        $byStore = $done->groupBy(fn ($d) => $d->store?->name ?? 'Store not named')->map(function ($g, $name) {
            $firstIssue = $g->map(fn ($d) => ($v = $d->storeIssues->sortBy('occurred_at')->first()) && $d->approved_at ? WorkingDays::elapsed($d->approved_at, $v->occurred_at) : null)->filter(fn ($x) => $x !== null);
            $requested = $g->sum(fn ($d) => (float) $d->items->sum('quantity'));
            $issued = $g->sum(fn ($d) => (float) $d->storeIssues->sum(fn ($v) => $v->lines->sum('quantity')));

            return [$name, $g->count(), $g->where('store_status', StoreRequisitionStatus::Issued)->count(), $g->where('store_status', StoreRequisitionStatus::Closed)->count(),
                $firstIssue->isNotEmpty() ? number_format($firstIssue->avg(), 1).' d' : '—', $requested > 0 ? round($issued / $requested * 100).'%' : '—'];
        })->values()->all();

        return ['tables' => [
            [
                'title' => 'Still open with the store', 'rows' => $openRows, 'foot' => null,
                'columns' => [['Requisition', 'left'], ['Subject', 'left'], ['From', 'left'], ['Store', 'left'], ['Status', 'left'], ['Approved', 'left'], ['Working days waiting', 'right']],
                'note' => 'The position as at now; the period does not apply.',
            ],
            [
                'title' => 'Approved in the period', 'rows' => $byStore, 'foot' => null,
                'columns' => [['Store', 'left'], ['Requisitions', 'right'], ['Issued in full', 'right'], ['Closed by the store', 'right'], ['Average time to first issue', 'right'], ['Quantity filled', 'right']],
                'note' => 'Time to first issue is in working days from final approval. Quantity filled is what was issued against what was requested.',
            ],
        ]];
    }

    /** Last 90 days unless given. @return array{from: Carbon, to: Carbon} */
    public static function period(?string $from, ?string $to): array
    {
        $to = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();
        $from = $from ? Carbon::parse($from)->startOfDay() : $to->copy()->subDays(89)->startOfDay();

        return ['from' => $from->min($to), 'to' => $to];
    }

    public static function money(float|string|null $v): string
    {
        return '₦'.number_format((float) $v, 2);
    }

    private static function signed(float $q): string
    {
        return $q > 0 ? '+'.StoreService::qty($q) : ($q < 0 ? '−'.StoreService::qty(abs($q)) : '0');
    }

    /** @return array<string, string> */
    public static function categories(): array
    {
        return StockCategory::options();
    }
}
