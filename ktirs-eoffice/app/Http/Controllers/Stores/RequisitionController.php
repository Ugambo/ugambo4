<?php

namespace App\Http\Controllers\Stores;

use App\Enums\DocumentType;
use App\Enums\StoreRequisitionStatus;
use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\Store;
use App\Models\User;
use App\Services\Stores\StoreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Approved store requisitions waiting for the store, and issuing against them. */
class RequisitionController extends Controller
{
    public function __construct(private StoreService $stores) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->canSeeStores(), 403);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_merge(['open', 'all'], array_keys(StoreRequisitionStatus::options())))],
            'store' => ['nullable', 'integer'],
            'directorate' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'open';

        $requisitions = Document::where('type', DocumentType::StoreRequisition->value)->whereNotNull('store_status')
            ->when($status === 'open', fn ($q) => $q->whereIn('store_status', [StoreRequisitionStatus::Awaiting->value, StoreRequisitionStatus::PartIssued->value]))
            ->when(! in_array($status, ['open', 'all'], true), fn ($q) => $q->where('store_status', $status))
            ->when($filters['store'] ?? null, fn ($q, $s) => $q->where('store_id', $s))
            ->when($filters['directorate'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$t}%")->orWhere('subject', 'like', "%{$t}%")))
            ->with(['creator', 'directorate', 'store', 'items'])
            ->orderByRaw($status === 'open' ? 'approved_at asc' : 'approved_at desc')
            ->paginate(30)->withQueryString();

        return view('stores.requisitions.index', [
            'requisitions' => $requisitions,
            'filters' => $filters + ['status' => $status],
            'statuses' => ['open' => 'Open (waiting or partly issued)'] + StoreRequisitionStatus::options() + ['all' => 'All'],
            'stores' => Store::options(false),
            'directorates' => Directorate::ordered()->pluck('name', 'id')->all(),
            'canManage' => $request->user()->canManageStores(),
        ]);
    }

    public function issueForm(Request $request, Document $document): View|RedirectResponse
    {
        abort_unless($request->user()->canManageStores() && $document->type === DocumentType::StoreRequisition, 403);
        if (! $this->stores->canIssue($document)) {
            return redirect()->route('documents.show', $document)->with('status', 'This requisition is not open with the store.');
        }
        $stores = Store::active()->orderBy('name')->get();
        $storeId = (int) ($request->query('store') ?: ($document->store_id ?? $stores->first()?->id));
        $store = $stores->firstWhere('id', $storeId) ?? $stores->first();
        $levels = $store ? StockLevel::where('store_id', $store->id)->pluck('quantity', 'stock_item_id') : collect();

        $lines = collect($this->stores->remaining($document))->map(function ($r) use ($levels) {
            $item = $this->stores->match($r['line']);
            $available = $item ? (float) ($levels[$item->id] ?? 0) : 0;

            return $r + ['item' => $item, 'available' => $available, 'suggest' => $item ? min($r['remaining'], $available) : 0];
        });

        return view('stores.requisitions.issue', [
            'document' => $document->load(['creator', 'directorate']),
            'store' => $store,
            'stores' => $stores,
            'lines' => $lines,
            'items' => StockItem::active()->orderBy('code')->get(),
            'stock' => $levels->map(fn ($q) => (float) $q)->all(),
            'people' => User::active()->orderBy('name')->get(['id', 'name', 'designation']),
            'previous' => $document->storeIssues()->with('lines.item')->get(),
        ]);
    }

    public function issue(Request $request, Document $document): RedirectResponse
    {
        abort_unless($request->user()->canManageStores() && $document->type === DocumentType::StoreRequisition, 403);
        $data = $request->validate([
            'store_id' => ['required', 'integer', Rule::exists('stores', 'id')->where('is_active', true)],
            'issued_to_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'collected_by' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array'],
            'lines.*.document_item_id' => ['required', 'integer'],
            'lines.*.stock_item_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $voucher = $this->stores->issue($document, Store::find($data['store_id']), $data['lines'], $request->user(),
            User::find($data['issued_to_id']), $data['collected_by'] ?? null, $data['notes'] ?? null);

        return redirect()->route('stores.vouchers.show', $voucher)->with('status', "Issued on {$voucher->number}. ".($document->fresh()->store_status === StoreRequisitionStatus::Issued ? 'The requisition is issued in full.' : 'Part of the requisition is still outstanding.'));
    }

    public function close(Request $request, Document $document): RedirectResponse
    {
        abort_unless($request->user()->canManageStores() && $document->type === DocumentType::StoreRequisition, 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->stores->closeRequisition($document, $request->user(), $data['reason']);

        return redirect()->route('stores.requisitions.index')->with('status', "{$document->reference} closed. The requester has been told why.");
    }
}
