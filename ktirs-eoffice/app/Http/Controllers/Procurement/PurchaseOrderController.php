<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\ProcurementKind;
use App\Enums\PurchaseOrderStatus;
use App\Models\Attachment;
use App\Models\PurchaseOrder;
use App\Models\StockItem;
use App\Models\Store;
use App\Models\Supplier;
use App\Services\Procurement\ProcurementPdf;
use App\Services\Procurement\PurchaseOrderService;
use App\Support\Attachments;
use App\Support\ProcurementAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The register of orders and contracts (each reader sees those they may: see ProcurementAccess::scopeOrders): delivery, certificate of completion, the payment voucher. */
class PurchaseOrderController extends Base
{
    public function __construct(private PurchaseOrderService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'supplier_id' => ['nullable', 'integer'], 'kind' => ['nullable', 'in:lpo,contract'],
            'status' => ['nullable', 'string', 'in:outstanding,late,to_pay,all,'.implode(',', array_keys(PurchaseOrderStatus::options()))],
        ]);
        $status = $filters['status'] ?? 'outstanding';
        $orders = ProcurementAccess::scopeOrders(PurchaseOrder::query(), $user)->with('supplier', 'request.directorate', 'voucher')
            ->when($status === 'outstanding', fn ($q) => $q->outstanding())
            ->when($status === 'late', fn ($q) => $q->late())
            ->when($status === 'to_pay', fn ($q) => $q->whereIn('status', [PurchaseOrderStatus::Delivered->value, PurchaseOrderStatus::Completed->value])->whereNull('voucher_document_id'))
            ->when(! in_array($status, ['outstanding', 'late', 'to_pay', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['supplier_id'] ?? null, fn ($q, $s) => $q->where('supplier_id', $s))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")
                ->orWhereHas('request', fn ($r) => $r->where('title', 'like', "%{$t}%")->orWhere('number', 'like', "%{$t}%"))))
            ->orderBy('due_on')->latest('id')->paginate(25)->withQueryString();

        return view('procurement.orders.index', [
            'orders' => $orders, 'filters' => ['status' => $status] + $filters, 'statuses' => PurchaseOrderStatus::options(),
            'suppliers' => ProcurementAccess::seesAll($user) ? Supplier::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function show(Request $request, PurchaseOrder $order): View
    {
        $user = $request->user();
        abort_unless(ProcurementAccess::canSeeOrder($user, $order), 403);
        $order->load('supplier', 'lines', 'request.directorate', 'request.requester', 'request.budgetLine', 'quotation', 'deliveries.store', 'deliveries.stockVoucher',
            'deliveries.receiver', 'deliveries.attachments', 'assets', 'voucher', 'issuer', 'certifier', 'events.user', 'attachments');
        $goods = $order->request->kind === ProcurementKind::Goods;
        $receives = $goods && $order->status->isOutstanding() && $user->canManageStores();

        return view('procurement.orders.show', [
            'order' => $order, 'goods' => $goods, 'officer' => ProcurementAccess::isOfficer($user), 'manager' => ProcurementAccess::isManager($user),
            'receives' => $receives, 'canCertify' => ! $goods && $order->status->isOutstanding() && ProcurementAccess::canCertify($user, $order),
            'stores' => $receives ? Store::active()->orderBy('name')->get(['id', 'name']) : collect(),
            'items' => $receives ? StockItem::active()->orderBy('name')->get(['id', 'code', 'name', 'unit']) : collect(),
        ]);
    }

    public function receive(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'], 'received_on' => ['required', 'date', 'before_or_equal:today'],
            'delivery_note' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array'], 'lines.*.quantity' => ['nullable', 'numeric', 'min:0'], 'lines.*.stock_item_id' => ['nullable', 'integer'],
        ] + Attachments::rules(), Attachments::messages());
        $this->service->receive($order, $data, $data['lines'], $request->user(), $request->file('attachments'));

        return back()->with('status', 'Delivery recorded.');
    }

    public function certify(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->certify($order, $data['note'], $request->user(), $request->file('attachments'));

        return back()->with('status', 'Completion certified. Procurement has been told.');
    }

    public function voucher(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $doc = $this->service->prepareVoucher($order, $request->user());

        return back()->with('status', 'Draft payment voucher prepared for '.$doc->creator?->name.' to check and send.');
    }

    public function cancel(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']]);
        $this->service->cancel($order, $data['note'], $request->user());

        return redirect()->route('procurement.requests.show', $order->purchase_request_id)->with('status', 'Order cancelled; the request is back with Procurement.');
    }

    public function comment(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->comment($order, $data['body'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Recorded.');
    }

    public function pdf(Request $request, PurchaseOrder $order, ProcurementPdf $pdf): Response
    {
        abort_unless(ProcurementAccess::canSeeOrder($request->user(), $order), 403);

        return $pdf->order($order);
    }

    public function attachment(Request $request, PurchaseOrder $order, Attachment $attachment): Response
    {
        abort_unless(ProcurementAccess::canSeeOrder($request->user(), $order), 403);

        return $this->download($request, $order, $attachment, $order->deliveries);
    }
}
