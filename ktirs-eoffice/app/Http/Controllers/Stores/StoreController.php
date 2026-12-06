<?php

namespace App\Http\Controllers\Stores;

use App\Enums\StockVoucherStatus;
use App\Enums\StoreRequisitionStatus;
use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\StockLevel;
use App\Models\StockVoucher;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The stores overview, and setting up the stores themselves. */
class StoreController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeStores(), 403);

        $stores = Store::with(['keeper', 'directorate'])->orderBy('name')->get();
        $levels = StockLevel::with('item')->get()->groupBy('store_id');
        $low = StockLevel::low()->with(['item', 'store'])->orderBy('quantity')->get();

        return view('stores.index', [
            'stores' => $stores->map(fn (Store $s) => [
                'store' => $s,
                'items' => ($levels[$s->id] ?? collect())->where('quantity', '>', 0)->count(),
                'value' => ($levels[$s->id] ?? collect())->sum(fn ($l) => $l->value()),
                'low' => $low->where('store_id', $s->id)->count(),
            ]),
            'low' => $low->take(10),
            'lowCount' => $low->count(),
            'awaiting' => Document::where('type', 'store_requisition')->whereIn('store_status', [StoreRequisitionStatus::Awaiting->value, StoreRequisitionStatus::PartIssued->value])
                ->with(['creator', 'directorate', 'store'])->orderBy('approved_at')->limit(10)->get(),
            'pending' => StockVoucher::where('status', StockVoucherStatus::Pending->value)->with(['store', 'recorder'])->latest('id')->get(),
            'recent' => StockVoucher::with(['store', 'party'])->latest('id')->limit(10)->get(),
            'canManage' => $user->canManageStores(),
            'approves' => $user->isEc() ? Store::pluck('id')->all() : $user->approvesStores(),
        ]);
    }

    public function setup(Request $request): View
    {
        abort_unless($request->user()->canManageStores(), 403);

        return view('stores.setup', ['stores' => Store::with(['keeper', 'directorate'])->orderBy('name')->get()]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->canManageStores(), 403);

        return view('stores.store-form', $this->formData(new Store(['is_active' => true])));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canManageStores(), 403);
        $store = Store::create($this->validated($request));

        return redirect()->route('stores.setup')->with('status', "{$store->name} added.");
    }

    public function edit(Request $request, Store $store): View
    {
        abort_unless($request->user()->canManageStores(), 403);

        return view('stores.store-form', $this->formData($store));
    }

    public function update(Request $request, Store $store): RedirectResponse
    {
        abort_unless($request->user()->canManageStores(), 403);
        $store->update($this->validated($request, $store));

        return redirect()->route('stores.setup')->with('status', "{$store->name} saved.");
    }

    private function formData(Store $store): array
    {
        return [
            'store' => $store,
            'directorates' => Directorate::ordered()->pluck('name', 'id')->all(),
            'keepers' => User::active()->orderBy('name')->get()->filter->canManageStores()->mapWithKeys(fn ($u) => [$u->id => $u->name.($u->designation ? ' — '.$u->designation : '')])->all(),
        ];
    }

    private function validated(Request $request, ?Store $store = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('stores', 'code')->ignore($store?->id)],
            'location' => ['nullable', 'string', 'max:255'],
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'],
            'keeper_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['code'] = strtoupper($data['code']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
