<?php

namespace App\Http\Controllers\Stores;

use App\Enums\StockCategory;
use App\Enums\StockVoucherKind;
use App\Http\Controllers\Controller;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Store;
use App\Services\Stores\StoreService;
use App\Support\CsvReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The stores catalogue: items, their stock in each store, and importing the catalogue with opening balances. */
class StockItemController extends Controller
{
    private const IMPORT_LIMIT = 2000;

    public function index(Request $request): View
    {
        abort_unless($request->user()->canSeeStores(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(StockCategory::class)],
            'store' => ['nullable', 'integer'],
            'stock' => ['nullable', 'in:low,out,inactive'],
        ]);
        $storeId = $filters['store'] ?? null;

        $items = StockItem::query()
            ->search($filters['q'] ?? null)
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when(($filters['stock'] ?? null) === 'inactive', fn ($q) => $q->where('is_active', false), fn ($q) => $q->where('is_active', true))
            ->when(($filters['stock'] ?? null) === 'low', fn ($q) => $q->whereHas('levels', fn ($l) => $l->low()->when($storeId, fn ($s) => $s->where('store_id', $storeId))))
            ->when(($filters['stock'] ?? null) === 'out', fn ($q) => $q->whereDoesntHave('levels', fn ($l) => $l->where('quantity', '>', 0)->when($storeId, fn ($s) => $s->where('store_id', $storeId))))
            ->with(['levels' => fn ($l) => $l->when($storeId, fn ($s) => $s->where('store_id', $storeId))])
            ->orderBy('code')->paginate(50)->withQueryString();

        return view('stores.items.index', [
            'items' => $items,
            'filters' => $filters,
            'categories' => StockCategory::options(),
            'stores' => Store::options(false),
            'canManage' => $request->user()->canManageStores(),
        ]);
    }

    public function show(Request $request, StockItem $item): View
    {
        abort_unless($request->user()->canSeeStores(), 403);

        return view('stores.items.show', [
            'item' => $item,
            'levels' => $item->levels()->with('store')->get()->sortBy('store.name'),
            'movements' => StockMovement::where('stock_item_id', $item->id)->with(['voucher.party', 'store'])->latest('id')->limit(25)->get(),
            'canManage' => $request->user()->canManageStores(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->canManageStores(), 403);

        return view('stores.items.form', ['item' => new StockItem(['is_active' => true, 'reorder_level' => 0]), 'categories' => StockCategory::options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canManageStores(), 403);
        $item = StockItem::create($this->validated($request));

        return redirect()->route('stores.items.show', $item)->with('status', "{$item->code} {$item->name} added to the catalogue.");
    }

    public function edit(Request $request, StockItem $item): View
    {
        abort_unless($request->user()->canManageStores(), 403);

        return view('stores.items.form', ['item' => $item, 'categories' => StockCategory::options()]);
    }

    public function update(Request $request, StockItem $item): RedirectResponse
    {
        abort_unless($request->user()->canManageStores(), 403);
        $data = $this->validated($request, $item);
        if (! $data['is_active'] && $item->levels()->where('quantity', '>', 0)->exists()) {
            throw ValidationException::withMessages(['is_active' => 'Issue, transfer or write off the stock of this item before taking it out of the catalogue.']);
        }
        $item->update($data);

        return redirect()->route('stores.items.show', $item)->with('status', 'Item saved.');
    }

    public function bin(Request $request, StockItem $item, StockLevel $level): RedirectResponse
    {
        abort_unless($request->user()->canManageStores() && $level->stock_item_id === $item->id, 403);
        $level->update($request->validate(['bin_location' => ['nullable', 'string', 'max:50']]));

        return back()->with('status', 'Shelf / bin location saved.');
    }

    // ---------------------------------------------------------------- import

    public function importForm(Request $request): View
    {
        abort_unless($request->user()->canManageStores(), 403);

        return view('stores.items.import', ['stores' => Store::active()->orderBy('name')->get(), 'categories' => StockCategory::options(), 'limit' => self::IMPORT_LIMIT]);
    }

    public function template(Request $request): Response
    {
        abort_unless($request->user()->canManageStores(), 403);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['code', 'name', 'category', 'unit', 'reorder_level', 'description', 'store_code', 'opening_quantity', 'unit_cost']);
            fputcsv($out, ['STN-001', 'A4 paper, 80gsm', 'stationery', 'ream', '20', '', 'MAIN', '150', '4500']);
            fputcsv($out, ['ICT-010', 'Toner cartridge, HP 85A', 'ict_consumables', 'piece', '5', 'For LaserJet P1102', 'MAIN', '12', '28000']);
            fclose($out);
        }, 'stores-catalogue-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(Request $request, StoreService $stores): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canManageStores(), 403);
        $request->validate(['csv' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        [$rows, $error] = CsvReader::read($request->file('csv')->getRealPath(), ['code', 'name', 'unit'], self::IMPORT_LIMIT);
        if ($error || count($rows) > self::IMPORT_LIMIT) {
            throw ValidationException::withMessages(['csv' => $error ?? 'Import at most '.self::IMPORT_LIMIT.' items at a time.']);
        }

        $storesByCode = Store::active()->get()->keyBy(fn ($s) => strtoupper($s->code));
        $problems = [];
        $clean = [];
        foreach ($rows as $n => $row) {
            $line = $n + 2;
            $category = $this->category($row['category'] ?? '');
            $code = strtoupper(trim($row['code']));
            if ($code === '' || $row['name'] === '' || $row['unit'] === '') {
                $problems[] = "Row {$line}: code, name and unit are required.";

                continue;
            }
            if (! preg_match('/^[A-Z0-9\-\/\.]{1,30}$/', $code)) {
                $problems[] = "Row {$line}: the code \"{$code}\" may only have letters, numbers, - / and . (at most 30).";

                continue;
            }
            $opening = ($row['opening_quantity'] ?? '') === '' ? null : $row['opening_quantity'];
            $store = null;
            if ($opening !== null) {
                $store = $storesByCode[strtoupper($row['store_code'] ?? '')] ?? null;
                if (! $store) {
                    $problems[] = "Row {$line}: give the store_code of an active store for the opening quantity.";

                    continue;
                }
                if (! is_numeric($opening) || (float) $opening < 0 || ! is_numeric($row['unit_cost'] ?? '') || (float) $row['unit_cost'] < 0) {
                    $problems[] = "Row {$line}: opening_quantity and unit_cost must be numbers of zero or more.";

                    continue;
                }
            }
            $clean[] = [
                'item' => [
                    'code' => $code, 'name' => mb_substr($row['name'], 0, 255), 'category' => $category, 'unit' => mb_substr($row['unit'], 0, 30),
                    'reorder_level' => is_numeric($row['reorder_level'] ?? '') ? max(0, (float) $row['reorder_level']) : 0,
                    'description' => ($row['description'] ?? '') ?: null,
                ],
                'store' => $store, 'opening' => $opening === null ? null : (float) $opening, 'cost' => (float) ($row['unit_cost'] ?? 0), 'line' => $line,
            ];
        }
        if ($problems) {
            throw ValidationException::withMessages(['csv' => array_slice($problems, 0, 15)]);
        }

        $created = $updated = 0;
        $skipped = [];
        DB::transaction(function () use ($clean, $stores, $user, &$created, &$updated, &$skipped) {
            $openings = [];
            foreach ($clean as $row) {
                $item = StockItem::where('code', $row['item']['code'])->first();
                if ($item) {
                    $item->update($row['item']);
                    $updated++;
                } else {
                    $item = StockItem::create($row['item'] + ['is_active' => true]);
                    $created++;
                }
                if ($row['opening'] > 0) {
                    $has = StockLevel::where('store_id', $row['store']->id)->where('stock_item_id', $item->id)->exists();
                    if ($has) {
                        $skipped[] = "row {$row['line']} ({$item->code} is already stocked in {$row['store']->name})";

                        continue;
                    }
                    $openings[$row['store']->id][] = ['stock_item_id' => $item->id, 'quantity' => $row['opening'], 'unit_cost' => $row['cost']];
                }
            }
            foreach ($openings as $storeId => $lines) {
                $stores->record(StockVoucherKind::Opening, Store::find($storeId), ['notes' => 'Opening balances imported from the catalogue file.'], $lines, $user);
            }
        });

        activity('stores')->causedBy($user)->event('catalogue_import')
            ->withProperties(['created' => $created, 'updated' => $updated, 'ip' => $request->ip()])->log('Imported the stores catalogue');

        return redirect()->route('stores.items.index')->with('status', "Catalogue imported: {$created} new, {$updated} updated."
            .($skipped ? ' Opening balance not entered for '.implode('; ', array_slice($skipped, 0, 5)).'. Use a stock adjustment for those.' : ''));
    }

    private function category(string $value): string
    {
        $value = strtolower(trim($value));
        foreach (StockCategory::cases() as $c) {
            if ($value === $c->value || $value === strtolower($c->label()) || str_starts_with(strtolower($c->label()), $value) && $value !== '') {
                return $c->value;
            }
        }

        return StockCategory::Other->value;
    }

    private function validated(Request $request, ?StockItem $item = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-\/\.]+$/', Rule::unique('stock_items', 'code')->ignore($item?->id)],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::enum(StockCategory::class)],
            'unit' => ['required', 'string', 'max:30'],
            'reorder_level' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['code'] = strtoupper($data['code']);
        $data['is_active'] = $item ? $request->boolean('is_active') : true;

        return $data;
    }
}
