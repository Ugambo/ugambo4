<?php

namespace App\Services\Procurement;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\ProcurementKind;
use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseRequestStatus;
use App\Enums\StockVoucherKind;
use App\Models\Document;
use App\Models\PurchaseDelivery;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\Store;
use App\Models\User;
use App\Services\Finance\BudgetService;
use App\Services\Stores\StoreService;
use App\Support\Attachments;
use App\Support\ProcurementAccess;
use App\Support\ReferenceNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Orders and contracts: issued from the award; goods received into a store (posting a Stores receipt
 * for the lines that are stock items), services and works certified done by the department that
 * asked; then a payment voucher is prepared for the department from the order and the supplier's
 * bank details. The head of Procurement may cancel an order nothing has been received on.
 */
class PurchaseOrderService
{
    use Concerns;

    public function __construct(private StoreService $stores) {}

    public function issue(PurchaseRequest $pr, User $by): PurchaseOrder
    {
        $quotation = $pr->awardedQuotation()->with('supplier')->firstOrFail();
        $order = DB::transaction(function () use ($pr, $quotation, $by) {
            $kind = $pr->kind->orderKind();
            $days = (int) ($quotation->delivery_days ?: Setting::get('procurement_delivery_days', 14));
            $order = PurchaseOrder::create([
                'number' => ReferenceNumber::purchaseOrder($kind === 'contract' ? 'CON' : 'LPO'), 'kind' => $kind, 'purchase_request_id' => $pr->id,
                'supplier_id' => $quotation->supplier_id, 'quotation_id' => $quotation->id, 'total' => $quotation->total, 'issued_on' => today(),
                'due_on' => today()->addDays($days), 'status' => PurchaseOrderStatus::Issued, 'issued_by' => $by->id,
            ]);
            foreach ($pr->lines as $i => $line) {
                $price = (float) $quotation->priceFor($line->id);
                $order->lines()->create([
                    'line_no' => $i + 1, 'description' => $line->description, 'unit' => $line->unit, 'quantity' => $line->quantity,
                    'unit_price' => $price, 'amount' => round((float) $line->quantity * $price, 2),
                ]);
            }
            $pr->forceFill(['status' => PurchaseRequestStatus::Ordered])->save();
            $this->event($pr, $by, $order->kindLabel().' '.$order->number.' issued to '.$quotation->supplier->name.'.');
            $this->event($order, $by, 'Issued to '.$quotation->supplier->name.' for '.BudgetService::naira($order->total).'; due '.$order->due_on->format('j M Y').'.');

            return $order;
        });
        $this->log($order, $by, 'order_issued', 'Issued '.$order->number.' to '.$order->supplier->name);
        $this->tell([$pr->requester, $pr->recommender], $by, $order->kindLabel().' issued for '.$pr->title,
            $order->supplier->name.', '.BudgetService::naira($order->total).'. Due '.$order->due_on->format('j M Y').'.', 'procurement.orders.show', [$order->id], $order->number);
        if ($pr->kind === ProcurementKind::Goods) {
            $this->tell(User::active()->get()->filter(fn (User $u) => $u->canManageStores()), $by, 'Goods expected: '.$order->number,
                $order->supplier->name.' is to deliver '.$pr->title.' by '.$order->due_on->format('j M Y').'.', 'procurement.orders.show', [$order->id], $order->number);
        }

        return $order;
    }

    /**
     * Goods received. Lines given a stock item are posted to the store as a Stores receipt at the order price; others
     * (a generator, furniture) are recorded as received, to be entered in the fixed-asset register.
     *
     * @param  array{store_id: int, received_on: string, delivery_note?: ?string, notes?: ?string}  $data
     * @param  array<int|string, array{quantity?: float|string|null, stock_item_id?: int|string|null}>  $lines  order line id =>
     */
    public function receive(PurchaseOrder $order, array $data, array $lines, User $by, ?array $files = null): PurchaseDelivery
    {
        if (! $by->canManageStores()) {
            throw new AuthorizationException('The storekeeper receives goods.');
        }
        if ($order->request->kind !== ProcurementKind::Goods || ! $order->status->isOutstanding()) {
            throw ValidationException::withMessages(['store_id' => 'This order is not waiting for goods.']);
        }
        $store = Store::active()->findOrFail($data['store_id']);
        $taken = [];
        $stock = [];
        $itemFor = [];
        foreach ($order->lines as $line) {
            $qty = (float) ($lines[$line->id]['quantity'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            if ($qty > $line->outstanding() + 0.0001) {
                throw ValidationException::withMessages(["lines.{$line->id}.quantity" => 'Only '.StoreService::qty($line->outstanding()).' of '.$line->description.' is still to come.']);
            }
            $taken[$line->id] = $qty;
            if ($itemId = (int) ($lines[$line->id]['stock_item_id'] ?? 0)) {
                $item = StockItem::find($itemId) ?? throw ValidationException::withMessages(["lines.{$line->id}.stock_item_id" => 'Choose a stock item from the list.']);
                $stock[] = ['stock_item_id' => $item->id, 'quantity' => $qty, 'unit_cost' => (float) $line->unit_price, 'note' => Str::limit($line->description, 200, '')];
                $itemFor[$line->id] = $item->id;
            }
        }
        if (! $taken) {
            throw ValidationException::withMessages(['lines' => 'Enter the quantity received on at least one line.']);
        }
        $delivery = DB::transaction(function () use ($order, $data, $by, $files, $store, $taken, $stock, $itemFor) {
            $voucher = $stock ? $this->stores->record(StockVoucherKind::Receipt, $store, [
                'supplier' => $order->supplier->name, 'supplier_reference' => $data['delivery_note'] ?? null, 'order_reference' => $order->number,
                'inspected_by' => $by->name, 'notes' => $data['notes'] ?? null, 'occurred_at' => $data['received_on'],
            ], $stock, $by) : null;
            $delivery = $order->deliveries()->create([
                'received_on' => $data['received_on'], 'delivery_note' => $data['delivery_note'] ?? null, 'store_id' => $store->id,
                'stock_voucher_id' => $voucher?->id, 'lines' => $taken, 'notes' => $data['notes'] ?? null, 'received_by' => $by->id,
            ]);
            foreach ($order->lines as $line) {
                if (isset($taken[$line->id])) {
                    $line->forceFill(['received_quantity' => round((float) $line->received_quantity + $taken[$line->id], 2), 'stock_item_id' => $itemFor[$line->id] ?? $line->stock_item_id])->save();
                }
            }
            Attachments::storeMany($files, $delivery, $by, 'delivery');
            $full = $order->lines()->get()->every(fn ($l) => $l->outstanding() <= 0.0001);
            $order->forceFill(['status' => $full ? PurchaseOrderStatus::Delivered : PurchaseOrderStatus::PartDelivered, 'completed_at' => $full ? now() : null])->save();
            $this->event($order, $by, ($full ? 'Delivered in full' : 'Part delivery received').' into '.$store->name
                .($voucher ? '; Stores receipt '.$voucher->number : '').($data['delivery_note'] ?? null ? ' (delivery note '.$data['delivery_note'].')' : '').'.');
            if ($full) {
                $order->request->forceFill(['status' => PurchaseRequestStatus::Completed, 'closed_at' => now()])->save();
                $this->event($order->request, $by, 'Goods delivered in full.');
            }

            return $delivery;
        });
        $order->refresh();
        $this->log($order, $by, 'goods_received', 'Received goods on '.$order->number);
        $this->tell(array_merge([$order->request->requester], ProcurementAccess::officers()->all()), $by,
            ($order->status === PurchaseOrderStatus::Delivered ? 'Delivered in full: ' : 'Part delivery: ').$order->request->title,
            'Received into '.$store->name.' on '.$delivery->received_on->format('j M Y').'.', 'procurement.orders.show', [$order->id], $order->number);

        return $delivery;
    }

    /** The department that asked certifies a service or works done to its satisfaction. */
    public function certify(PurchaseOrder $order, string $note, User $by, ?array $files = null): void
    {
        if (! ProcurementAccess::canCertify($by, $order)) {
            throw new AuthorizationException('The head of the department or unit that asked certifies the work done.');
        }
        if ($order->request->kind === ProcurementKind::Goods || ! $order->status->isOutstanding()) {
            throw ValidationException::withMessages(['note' => 'This order is not waiting for a certificate of completion.']);
        }
        DB::transaction(function () use ($order, $note, $by, $files) {
            foreach ($order->lines as $line) {
                $line->forceFill(['received_quantity' => $line->quantity])->save();
            }
            $order->forceFill(['status' => PurchaseOrderStatus::Completed, 'completed_at' => now(), 'certified_by' => $by->id, 'completion_note' => $note])->save();
            Attachments::storeMany($files, $order, $by, 'completion');
            $this->event($order, $by, 'Certified completed: '.$note);
            $order->request->forceFill(['status' => PurchaseRequestStatus::Completed, 'closed_at' => now()])->save();
            $this->event($order->request, $by, 'Certified completed.');
        });
        $this->log($order, $by, 'order_certified', 'Certified '.$order->number.' completed');
        $this->tell(ProcurementAccess::officers(), $by, 'Completion certified: '.$order->number, $order->request->title.'. The payment voucher can now be prepared.',
            'procurement.orders.show', [$order->id], $order->number);
    }

    /**
     * A draft payment voucher for the department that asked, from the order: the supplier as payee with its bank details,
     * charged to the request's budget line. It is the requester's draft (or their Director's), to check and send for approval.
     */
    public function prepareVoucher(PurchaseOrder $order, User $by): Document
    {
        if (! ProcurementAccess::isOfficer($by)) {
            throw new AuthorizationException('Procurement prepares the payment voucher.');
        }
        if (! $order->status->isFulfilled()) {
            throw ValidationException::withMessages(['order' => 'The voucher is prepared once the goods are delivered or the work certified.']);
        }
        if ($order->voucher) {
            throw ValidationException::withMessages(['order' => 'A voucher has already been prepared: '.($order->voucher->reference ?? 'draft').'.']);
        }
        $pr = $order->request;
        $author = $pr->requester?->is_active && $pr->requester->directorate_id === $pr->directorate_id ? $pr->requester : $pr->directorate->head;
        if (! $author || ! $author->is_active) {
            throw ValidationException::withMessages(['order' => $pr->directorate->name.' has no head recorded to prepare the voucher for.']);
        }
        $supplier = $order->supplier;
        $doc = DB::transaction(function () use ($order, $by, $pr, $author, $supplier) {
            $doc = new Document([
                'type' => DocumentType::Voucher, 'subject' => Str::limit('Payment to '.$supplier->name.' for '.$pr->title.' ('.$order->number.')', 250, ''),
                'body' => '', 'meta' => array_filter([
                    'payee_name' => $supplier->name, 'payee_bank' => $supplier->bank_name, 'payee_account' => $supplier->bank_account,
                    'budget_line_id' => $pr->budget_line_id, 'budget_head' => $pr->budgetLine?->label(),
                ]), 'total_amount' => $order->total,
            ]);
            $doc->created_by = $author->id;
            $doc->composed_by = $author->is($by) ? null : $by->id;
            $doc->directorate_id = $pr->directorate_id;
            $doc->department_id = $author->department_id;
            $doc->budget_line_id = $pr->budget_line_id;
            $doc->status = DocumentStatus::Draft;
            $doc->save();
            foreach ($order->lines as $i => $line) {
                $doc->items()->create(['line_no' => $i + 1, 'description' => Str::limit($line->description.' ('.$order->number.')', 250, ''),
                    'quantity' => $line->quantity, 'unit_price' => $line->unit_price, 'amount' => $line->amount]);
            }
            $order->forceFill(['voucher_document_id' => $doc->id])->save();
            $this->event($order, $by, 'Payment voucher prepared as a draft for '.$author->name.'.');

            return $doc;
        });
        $this->log($order, $by, 'voucher_prepared', 'Prepared the payment voucher for '.$order->number);
        $this->tell([$author], $by, 'Payment voucher to check and send: '.$order->number,
            'A draft voucher for '.$supplier->name.', '.BudgetService::naira($order->total).', is in your drafts. Check it and send it for approval.',
            'documents.edit', [$doc->id], $order->number);

        return $doc;
    }

    /** The head of Procurement cancels an order nothing has been received on; the request goes back to be awarded again. */
    public function cancel(PurchaseOrder $order, string $note, User $by): void
    {
        if (! ProcurementAccess::isManager($by)) {
            throw new AuthorizationException('The head of Procurement cancels orders.');
        }
        if ($order->status !== PurchaseOrderStatus::Issued || $order->deliveries()->exists()) {
            throw ValidationException::withMessages(['note' => 'Only an order on which nothing has been received can be cancelled.']);
        }
        DB::transaction(function () use ($order, $note, $by) {
            $order->forceFill(['status' => PurchaseOrderStatus::Cancelled])->save();
            $this->event($order, $by, 'Cancelled: '.$note);
            $order->request->forceFill(['status' => PurchaseRequestStatus::Sourcing, 'awarded_quotation_id' => null, 'awarded_by' => null, 'awarded_at' => null, 'award_note' => null])->save();
            $this->event($order->request, $by, $order->number.' cancelled ('.$note.'); back to Procurement to award again.');
        });
        $this->log($order, $by, 'order_cancelled', 'Cancelled '.$order->number);
        $this->tell([$order->request->requester], $by, 'Order cancelled: '.$order->number, $note, 'procurement.requests.show', [$order->purchase_request_id], $order->number);
    }

    public function comment(PurchaseOrder $order, string $body, ?array $files, User $by): void
    {
        if (! ProcurementAccess::canSeeOrder($by, $order)) {
            throw new AuthorizationException('You cannot write on this order.');
        }
        DB::transaction(function () use ($order, $body, $files, $by) {
            $this->event($order, $by, $body.($files ? ' ('.count($files).' paper(s) attached)' : ''), 'comment');
            Attachments::storeMany($files, $order, $by, 'comment');
        });
        $this->tell(array_merge([$order->request->requester, $order->issuer], ProcurementAccess::officers()->all()), $by, 'On '.$order->number,
            $by->name.': '.Str::limit($body, 200), 'procurement.orders.show', [$order->id], $order->number);
    }
}
