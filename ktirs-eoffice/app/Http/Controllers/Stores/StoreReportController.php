<?php

namespace App\Http\Controllers\Stores;

use App\Enums\StockCategory;
use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\Store;
use App\Services\Stores\StoreReportService;
use App\Services\Stores\StoreService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Stores reports and the bin card of an item, on screen or exported to Excel (CSV) or PDF. */
class StoreReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, StoreReportService $reports, string $report = 'position'): View|Response
    {
        $user = $request->user();
        abort_unless($user->canSeeStores(), 403);
        abort_unless(isset(StoreReportService::REPORTS[$report]), 404);
        $filters = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'store' => ['nullable', 'integer'], 'category' => ['nullable', Rule::enum(StockCategory::class)],
            'export' => ['nullable', 'in:csv,pdf'],
        ]);
        $period = StoreReportService::period($filters['from'] ?? null, $filters['to'] ?? null);
        $result = $reports->build($report, $period + $filters);
        $store = ($filters['store'] ?? null) ? Store::find($filters['store']) : null;
        $subtitle = $period['from']->format('j M Y').' to '.$period['to']->format('j M Y').' · '.($store?->name ?? 'All stores')
            .(($filters['category'] ?? null) ? ' · '.StockCategory::from($filters['category'])->label() : '');

        if ($export = $filters['export'] ?? null) {
            activity('stores')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported stores report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('stores-'.$report, $result, $subtitle) : $this->reportPdf('stores-'.$report, $result, $subtitle, $user);
        }

        return view('stores.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'reports' => StoreReportService::REPORTS,
            'filters' => $filters + ['from' => $period['from']->toDateString(), 'to' => $period['to']->toDateString()],
            'stores' => Store::options(false), 'categories' => StockCategory::options(),
        ]);
    }

    /** The bin card: every movement of one item in one store, with the running balance. */
    public function binCard(Request $request, StockItem $item): View|Response
    {
        $user = $request->user();
        abort_unless($user->canSeeStores(), 403);
        $filters = $request->validate(['store' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'export' => ['nullable', 'in:csv,pdf']]);
        $stores = Store::whereIn('id', $item->levels()->pluck('store_id'))->orderBy('name')->get();
        $store = $stores->firstWhere('id', (int) ($filters['store'] ?? 0)) ?? $stores->first();
        $period = StoreReportService::period($filters['from'] ?? null, $filters['to'] ?? null);

        $rows = [];
        $opening = 0.0;
        if ($store) {
            $opening = (float) StockMovement::where('store_id', $store->id)->where('stock_item_id', $item->id)->where('moved_at', '<', $period['from'])->sum('change');
            $movements = StockMovement::where('store_id', $store->id)->where('stock_item_id', $item->id)
                ->whereBetween('moved_at', [$period['from'], $period['to']])->with(['voucher.party', 'voucher.document', 'voucher.toStore', 'voucher.store', 'voucher.directorate'])
                ->orderBy('moved_at')->orderBy('id')->get();
            $balance = $opening;
            foreach ($movements as $m) {
                $balance += (float) $m->change;
                $v = $m->voucher;
                $rows[] = [
                    $m->moved_at->format('j M Y'), ['text' => $v->number, 'url' => route('stores.vouchers.show', $v)], $v->kind->shortLabel(), self::particulars($v, (float) $m->change),
                    (float) $m->change > 0 ? StoreService::qty($m->change) : '', (float) $m->change < 0 ? StoreService::qty(abs((float) $m->change)) : '',
                    StoreService::qty($balance), StoreReportService::money($m->unit_cost),
                ];
            }
        }
        $result = [
            'title' => 'Bin card: '.$item->code.' '.$item->name,
            'intro' => 'Unit: '.$item->unit.'. Every receipt, issue and adjustment of this item in the store, with the running balance.',
            'tables' => [[
                'title' => ($store?->name ?? 'No store holds this item').' · opening balance '.StoreService::qty($opening),
                'columns' => [['Date', 'left'], ['Voucher', 'left'], ['Kind', 'left'], ['Particulars', 'left'], ['In', 'right'], ['Out', 'right'], ['Balance', 'right'], ['Unit cost', 'right']],
                'rows' => $rows, 'foot' => ['Closing balance', '', '', '', '', '', StoreService::qty($balance ?? $opening), ''],
            ]],
        ];
        $subtitle = $period['from']->format('j M Y').' to '.$period['to']->format('j M Y').' · '.($store?->name ?? '—');

        if ($export = $filters['export'] ?? null) {
            activity('stores')->causedBy($user)->performedOn($item)->event('export')
                ->withProperties(['bin_card' => $item->code, 'store' => $store?->code, 'format' => $export, 'ip' => $request->ip()])->log('Exported a bin card');

            return $export === 'csv' ? $this->reportCsv('bin-card-'.$item->code, $result, $subtitle) : $this->reportPdf('bin-card-'.$item->code, $result, $subtitle, $user);
        }

        return view('stores.items.bin-card', [
            'item' => $item, 'store' => $store, 'stores' => $stores, 'result' => $result, 'subtitle' => $subtitle,
            'filters' => $filters + ['from' => $period['from']->toDateString(), 'to' => $period['to']->toDateString()],
        ]);
    }

    private static function particulars($v, float $change): string
    {
        return match ($v->kind->value) {
            'receipt' => 'From '.$v->supplier.($v->supplier_reference ? ' ('.$v->supplier_reference.')' : ''),
            'issue' => 'To '.($v->party?->name ?? '—').($v->directorate ? ', '.$v->directorate->abbreviation : '').($v->document ? ' · '.$v->document->reference : ''),
            'return' => 'Returned by '.($v->party?->name ?? '—'),
            'transfer' => $change < 0 ? 'To '.$v->toStore?->name : 'From '.$v->store?->name,
            'adjustment' => $v->reason?->label() ?? 'Adjustment',
            'count' => 'Stock count difference',
            default => 'Opening balance',
        };
    }
}
