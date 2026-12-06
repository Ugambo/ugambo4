<?php

namespace App\Http\Controllers\Stores;

use App\Enums\StockCategory;
use App\Http\Controllers\Controller;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\Store;
use App\Services\Stores\StoreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A stock count (stocktake): the count sheet, and recording what was counted. */
class StockCountController extends Controller
{
    public function create(Request $request): View
    {
        abort_unless($request->user()->canManageStores(), 403);
        $filters = $request->validate(['store' => ['nullable', 'integer'], 'category' => ['nullable', Rule::enum(StockCategory::class)], 'all' => ['nullable', 'boolean']]);
        $stores = Store::active()->orderBy('name')->get();
        $store = $stores->firstWhere('id', (int) ($filters['store'] ?? 0)) ?? $stores->first();

        $levels = $store ? StockLevel::where('store_id', $store->id)->get()->keyBy('stock_item_id') : collect();
        $items = StockItem::active()
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            // By default the sheet lists what the store holds or has held; "all" adds every catalogue item
            ->when(! ($filters['all'] ?? false), fn ($q) => $q->whereIn('id', $levels->keys()->all() ?: [0]))
            ->orderBy('category')->orderBy('code')->get();

        return view('stores.counts.create', [
            'store' => $store, 'stores' => $stores, 'items' => $items, 'levels' => $levels,
            'filters' => $filters, 'categories' => StockCategory::options(),
        ]);
    }

    public function store(Request $request, StoreService $stores): RedirectResponse
    {
        abort_unless($request->user()->canManageStores(), 403);
        $data = $request->validate([
            'store_id' => ['required', 'integer', Rule::exists('stores', 'id')->where('is_active', true)],
            'counted' => ['required', 'array'],
            'counted.*' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $voucher = $stores->count(Store::find($data['store_id']), $data['counted'], $request->user(), $data['notes'] ?? null);

        return redirect()->route('stores.vouchers.show', $voucher)->with('status', $voucher->isPending()
            ? "Count {$voucher->number} recorded. The differences change stock once {$voucher->store->approver()?->name} approves them."
            : "Count {$voucher->number} recorded. Everything counted agrees with the records.");
    }
}
