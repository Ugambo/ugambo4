<?php

namespace App\Http\Controllers\Stores;

use App\Enums\AdjustmentReason;
use App\Enums\StockVoucherKind;
use App\Enums\StockVoucherStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockVoucher;
use App\Models\Store;
use App\Models\User;
use App\Services\DocumentPdfService;
use App\Services\Stores\StoreService;
use App\Support\Attachments;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Store vouchers: the register, recording receipts/returns/adjustments/transfers/opening balances, approval, receipt and print. */
class VoucherController extends Controller
{
    public function __construct(private StoreService $stores) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->canSeeStores(), 403);
        $filters = $request->validate([
            'kind' => ['nullable', Rule::enum(StockVoucherKind::class)],
            'status' => ['nullable', Rule::enum(StockVoucherStatus::class)],
            'store' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
            'unconfirmed' => ['nullable', 'boolean'],
        ]);

        $vouchers = StockVoucher::query()
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['store'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('store_id', $s)->orWhere('to_store_id', $s)))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('occurred_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('occurred_at', '<=', $d))
            ->when($filters['unconfirmed'] ?? null, fn ($q) => $q->where('kind', StockVoucherKind::Issue->value)->whereNull('acknowledged_at'))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('supplier', 'like', "%{$t}%")
                ->orWhere('supplier_reference', 'like', "%{$t}%")->orWhere('order_reference', 'like', "%{$t}%")
                ->orWhereHas('document', fn ($d) => $d->where('reference', 'like', "%{$t}%"))))
            ->with(['store', 'toStore', 'party', 'document', 'directorate'])
            ->latest('occurred_at')->latest('id')->paginate(40)->withQueryString();

        return view('stores.vouchers.index', [
            'vouchers' => $vouchers,
            'filters' => $filters,
            'kinds' => StockVoucherKind::options(),
            'statuses' => collect(StockVoucherStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(),
            'stores' => Store::options(false),
            'canManage' => $request->user()->canManageStores(),
        ]);
    }

    public function create(Request $request, string $kind): View
    {
        abort_unless($request->user()->canManageStores(), 403);
        $kind = $this->recordable($kind);
        $stores = Store::active()->orderBy('name')->get();

        return view('stores.vouchers.form', [
            'kind' => $kind,
            'stores' => $stores,
            'items' => StockItem::active()->orderBy('code')->get(),
            'stock' => StockLevel::whereIn('store_id', $stores->pluck('id'))->get()
                ->groupBy('store_id')->map(fn ($g) => $g->mapWithKeys(fn ($l) => [$l->stock_item_id => ['q' => (float) $l->quantity, 'c' => (float) $l->average_cost]]))->all(),
            'people' => User::active()->orderBy('name')->get(['id', 'name', 'designation']),
            'reasons' => AdjustmentReason::options(),
            'attachmentExtensions' => Attachments::extensions(),
            'preselect' => ['store' => $request->integer('store') ?: null, 'item' => $request->integer('item') ?: null],
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        abort_unless($request->user()->canManageStores(), 403);
        $kind = $this->recordable($kind);
        $data = $request->validate([
            'store_id' => ['required', 'integer', Rule::exists('stores', 'id')->where('is_active', true)],
            'to_store_id' => [Rule::requiredIf($kind === StockVoucherKind::Transfer), 'nullable', 'integer', 'different:store_id'],
            'party_user_id' => [Rule::requiredIf($kind === StockVoucherKind::Return), 'nullable', 'integer', Rule::exists('users', 'id')],
            'occurred_at' => ['required', 'date', 'before_or_equal:now'],
            'supplier' => [Rule::requiredIf($kind === StockVoucherKind::Receipt), 'nullable', 'string', 'max:255'],
            'supplier_reference' => ['nullable', 'string', 'max:100'],
            'order_reference' => ['nullable', 'string', 'max:100'],
            'inspected_by' => ['nullable', 'string', 'max:255'],
            'reason' => [Rule::requiredIf($kind === StockVoucherKind::Adjustment), 'nullable', Rule::enum(AdjustmentReason::class)],
            'notes' => [Rule::requiredIf(in_array($kind, [StockVoucherKind::Adjustment, StockVoucherKind::Return], true)), 'nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'max:200'],
            'lines.*.stock_item_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['nullable', 'numeric', 'between:-99999999,99999999'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
            ...Attachments::rules(),
        ], Attachments::messages() + ['notes.required' => 'Explain the reason in the notes.']);

        if ($kind === StockVoucherKind::Receipt) {
            foreach ($data['lines'] as $i => $line) {
                if (! empty($line['stock_item_id']) && ($line['unit_cost'] ?? '') === '') {
                    return back()->withInput()->withErrors(['lines' => 'Enter the unit cost of every item received (from the invoice or delivery note).']);
                }
            }
        }

        $voucher = $this->stores->record($kind, Store::find($data['store_id']), $data, $data['lines'], $request->user(), $request->file('attachments'));

        return redirect()->route('stores.vouchers.show', $voucher)->with('status', $voucher->isPending()
            ? "{$voucher->number} recorded. It changes stock once {$voucher->store->approver()?->name} approves it."
            : "{$voucher->number} posted.");
    }

    public function show(Request $request, StockVoucher $voucher): View
    {
        $user = $request->user();
        abort_unless($this->canView($voucher, $user), 403);
        $voucher->load(['lines.item', 'lines.documentItem', 'store', 'toStore', 'party', 'recorder', 'decider', 'acknowledger', 'document', 'directorate', 'attachments']);

        return view('stores.vouchers.show', [
            'voucher' => $voucher,
            'canDecide' => $this->stores->canDecide($voucher, $user),
            'canAcknowledge' => $voucher->awaitsAcknowledgment() && $this->stores->mayAcknowledge($voucher, $user),
            'approver' => $voucher->store->approver(),
        ]);
    }

    public function approve(Request $request, StockVoucher $voucher): RedirectResponse
    {
        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:1000']]);
        $this->stores->approve($voucher, $request->user(), $data['decision_note'] ?? null);

        return back()->with('status', "{$voucher->number} approved and posted to stock.");
    }

    public function reject(Request $request, StockVoucher $voucher): RedirectResponse
    {
        $data = $request->validate(['decision_note' => ['required', 'string', 'min:5', 'max:1000']], ['decision_note.required' => 'Say why it is not approved.']);
        $this->stores->reject($voucher, $request->user(), $data['decision_note']);

        return back()->with('status', "{$voucher->number} not approved. Stock is unchanged.");
    }

    public function acknowledge(Request $request, StockVoucher $voucher): RedirectResponse
    {
        $this->stores->acknowledge($voucher, $request->user());

        return back()->with('status', 'Thank you. You have confirmed you received these items.');
    }

    public function pdf(Request $request, StockVoucher $voucher): Response
    {
        abort_unless($this->canView($voucher, $request->user()), 403);
        $voucher->load(['lines.item', 'store', 'toStore', 'party', 'recorder', 'decider', 'acknowledger', 'document', 'directorate']);
        activity('stores')->causedBy($request->user())->performedOn($voucher)->event('download')
            ->withProperties(['number' => $voucher->number, 'ip' => $request->ip()])->log('Printed a store voucher');

        return Pdf::loadView('pdf.store-voucher', [
            'voucher' => $voucher,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name')],
            'logo' => app(DocumentPdfService::class)->logoDataUri(),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])
            ->download(str_replace('/', '-', $voucher->number).'.pdf');
    }

    public function attachment(Request $request, StockVoucher $voucher, Attachment $attachment): Response
    {
        abort_unless($this->canView($voucher, $request->user()), 403);
        abort_unless($attachment->attachable_type === $voucher->getMorphClass() && (int) $attachment->attachable_id === $voucher->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('stores')->causedBy($request->user())->performedOn($voucher)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a store voucher attachment');

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Stores staff, plus the person items were issued to and the author of the requisition. */
    private function canView(StockVoucher $voucher, User $user): bool
    {
        return $user->canSeeStores() || $this->stores->mayAcknowledge($voucher, $user);
    }

    private function recordable(string $kind): StockVoucherKind
    {
        $kind = StockVoucherKind::tryFrom($kind);
        abort_unless($kind && in_array($kind, StockVoucherKind::recordable(), true), 404);

        return $kind;
    }
}
