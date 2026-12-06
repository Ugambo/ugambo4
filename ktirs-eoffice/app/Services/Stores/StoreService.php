<?php

namespace App\Services\Stores;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\MovementAction;
use App\Enums\StockVoucherKind;
use App\Enums\StockVoucherStatus;
use App\Enums\StoreRequisitionStatus;
use App\Models\Document;
use App\Models\DocumentItem;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockVoucher;
use App\Models\Store;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\DocumentWorkflow;
use App\Support\Attachments;
use App\Support\ReferenceNumber;
use App\Support\Roles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Every change to stock goes through a voucher posted here, line by line, into
 * the stock ledger (stock_movements) under a row lock on the stock level.
 * Stock never goes below zero. Receipts set the weighted average cost; issues,
 * returns, transfers and write-offs move stock at that cost.
 */
class StoreService
{
    /** Items that fell to their reorder level while posting, notified after the transaction. */
    private array $fellLow = [];

    public function __construct(private DocumentWorkflow $workflow) {}

    // ---------------------------------------------------------------- vouchers

    /**
     * Records a receipt, return, adjustment, transfer or opening balance.
     * $lines: [['stock_item_id', 'quantity', 'unit_cost'?, 'note'?], ...]. Adjustments wait for approval.
     */
    public function record(StockVoucherKind $kind, Store $store, array $data, array $lines, User $by, ?array $files = null): StockVoucher
    {
        if ($kind === StockVoucherKind::Issue || $kind === StockVoucherKind::Count) {
            throw new \LogicException('Issues and counts have their own methods.');
        }
        $toStore = $kind === StockVoucherKind::Transfer ? Store::active()->find($data['to_store_id'] ?? 0) : null;
        if ($kind === StockVoucherKind::Transfer && (! $toStore || $toStore->is($store))) {
            throw ValidationException::withMessages(['to_store_id' => 'Choose the store the items go to.']);
        }
        if ($kind === StockVoucherKind::Return && empty($data['party_user_id'])) {
            throw ValidationException::withMessages(['party_user_id' => 'Choose who returned the items.']);
        }
        $lines = $this->cleanLines($lines, signed: $kind === StockVoucherKind::Adjustment);

        $voucher = DB::transaction(function () use ($kind, $store, $data, $lines, $by, $files, $toStore) {
            $voucher = $this->newVoucher($kind, $store, $data, $by);
            $voucher->to_store_id = $toStore?->id;
            $voucher->party_user_id = $data['party_user_id'] ?? null;
            $voucher->directorate_id = $kind === StockVoucherKind::Return ? User::find($data['party_user_id'])?->directorate_id : null;
            $voucher->status = $kind->needsApproval() ? StockVoucherStatus::Pending : StockVoucherStatus::Posted;
            $voucher->save();
            foreach ($lines as $line) {
                $voucher->lines()->create($line);
            }
            Attachments::storeMany($files, $voucher, $by);

            if ($voucher->isPosted()) {
                $this->post($voucher);
            }
            $this->log($voucher, $by, $voucher->isPending() ? 'submitted' : 'posted');

            return $voucher;
        });

        if ($voucher->isPending()) {
            $this->askForApproval($voucher);
        }
        $this->notifyLowStock();

        return $voucher->fresh(['lines.item', 'store']);
    }

    /**
     * Issues items against an approved store requisition.
     * $lines: [['document_item_id', 'stock_item_id', 'quantity'], ...]; a line with no quantity is not issued now.
     */
    public function issue(Document $requisition, Store $store, array $lines, User $by, ?User $to = null, ?string $collectedBy = null, ?string $notes = null): StockVoucher
    {
        if (! $this->canIssue($requisition)) {
            throw ValidationException::withMessages(['lines' => 'Only an approved store requisition that is still open can be issued.']);
        }
        $remaining = $this->remaining($requisition);
        $clean = [];
        foreach ($lines as $line) {
            $qty = round((float) ($line['quantity'] ?? 0), 2);
            if ($qty <= 0) {
                continue;
            }
            $docItemId = (int) ($line['document_item_id'] ?? 0);
            if (! array_key_exists($docItemId, $remaining)) {
                throw ValidationException::withMessages(['lines' => 'A line does not belong to this requisition.']);
            }
            if ($qty > $remaining[$docItemId]['remaining'] + 0.001) {
                throw ValidationException::withMessages(['lines' => 'You cannot issue more of "'.$remaining[$docItemId]['description'].'" than is still outstanding ('.self::qty($remaining[$docItemId]['remaining']).').']);
            }
            $item = StockItem::active()->find($line['stock_item_id'] ?? 0);
            if (! $item) {
                throw ValidationException::withMessages(['lines' => 'Choose the store item for "'.$remaining[$docItemId]['description'].'".']);
            }
            $clean[] = ['stock_item_id' => $item->id, 'document_item_id' => $docItemId, 'quantity' => $qty,
                'quantity_requested' => $remaining[$docItemId]['requested']];
        }
        if (! $clean) {
            throw ValidationException::withMessages(['lines' => 'Enter how much of at least one item you are issuing.']);
        }
        $to ??= $requisition->creator;

        $voucher = DB::transaction(function () use ($requisition, $store, $clean, $by, $to, $collectedBy, $notes) {
            $voucher = $this->newVoucher(StockVoucherKind::Issue, $store, ['notes' => $notes, 'collected_by' => $collectedBy], $by);
            $voucher->forceFill([
                'status' => StockVoucherStatus::Posted,
                'document_id' => $requisition->id,
                'party_user_id' => $to?->id,
                'directorate_id' => $requisition->directorate_id,
            ])->save();
            foreach ($clean as $line) {
                $voucher->lines()->create($line);
            }
            $this->post($voucher);

            $outstanding = collect($this->remaining($requisition->fresh()))->sum('remaining');
            $requisition->forceFill(['store_status' => $outstanding > 0 ? StoreRequisitionStatus::PartIssued : StoreRequisitionStatus::Issued])->save();
            $this->workflow->recordStore($requisition, $by, MovementAction::StoreIssued, 'Issued on '.$voucher->number.' from '.$store->name
                .($outstanding > 0 ? '. Part of the requisition is still outstanding.' : '. Issued in full.'));
            $this->log($voucher, $by, 'posted');

            return $voucher;
        });

        if ($to) {
            Notification::send($to, new OfficeNotice('Store items issued to you', $voucher->number.' for '.$requisition->reference.': please confirm you received them.',
                'stores.vouchers.show', [$voucher->id], $voucher->number));
        }
        $this->notifyLowStock();

        return $voucher->fresh(['lines.item']);
    }

    /** Closes what is left of a requisition (out of stock, no longer needed…), with a reason for the requester. */
    public function closeRequisition(Document $requisition, User $by, string $reason): void
    {
        if (! $this->canIssue($requisition)) {
            throw ValidationException::withMessages(['reason' => 'This requisition is not open with the store.']);
        }
        DB::transaction(function () use ($requisition, $by, $reason) {
            $requisition->forceFill(['store_status' => StoreRequisitionStatus::Closed])->save();
            $this->workflow->recordStore($requisition, $by, MovementAction::StoreClosed, $reason);
            activity('stores')->causedBy($by)->performedOn($requisition)->event('requisition_closed')
                ->withProperties(['reference' => $requisition->reference, 'reason' => $reason, 'ip' => request()?->ip()])->log('Closed a store requisition');
        });
        if ($requisition->creator) {
            Notification::send($requisition->creator, new OfficeNotice('Store requisition closed by the store', $requisition->reference.': '.$reason,
                'documents.show', [$requisition->id], $requisition->reference));
        }
    }

    /**
     * A stock count: $counted is [stock_item_id => counted quantity] for the items counted.
     * Differences wait for approval; a count with none is posted at once.
     */
    public function count(Store $store, array $counted, User $by, ?string $notes = null): StockVoucher
    {
        $levels = StockLevel::where('store_id', $store->id)->get()->keyBy('stock_item_id');
        $lines = [];
        foreach ($counted as $itemId => $qty) {
            if ($qty === null || $qty === '') {
                continue;
            }
            if (! is_numeric($qty) || (float) $qty < 0) {
                throw ValidationException::withMessages(['counted' => 'Counted quantities must be zero or more.']);
            }
            $item = StockItem::find((int) $itemId);
            if (! $item) {
                continue;
            }
            $system = (float) ($levels[$item->id]->quantity ?? 0);
            $lines[] = ['stock_item_id' => $item->id, 'system_quantity' => $system, 'counted_quantity' => round((float) $qty, 2),
                'quantity' => round((float) $qty - $system, 2)];
        }
        if (! $lines) {
            throw ValidationException::withMessages(['counted' => 'Enter the counted quantity of at least one item.']);
        }
        $differs = collect($lines)->contains(fn ($l) => abs($l['quantity']) > 0.001);

        $voucher = DB::transaction(function () use ($store, $lines, $by, $notes, $differs) {
            $voucher = $this->newVoucher(StockVoucherKind::Count, $store, ['notes' => $notes], $by);
            $voucher->status = $differs ? StockVoucherStatus::Pending : StockVoucherStatus::Posted;
            $voucher->save();
            foreach ($lines as $line) {
                $voucher->lines()->create($line);
            }
            $this->log($voucher, $by, $differs ? 'submitted' : 'posted');

            return $voucher;
        });
        if ($differs) {
            $this->askForApproval($voucher);
        }

        return $voucher->fresh(['lines.item']);
    }

    public function approve(StockVoucher $voucher, User $approver, ?string $note): StockVoucher
    {
        $this->assertCanDecide($voucher, $approver);
        DB::transaction(function () use ($voucher, $approver, $note) {
            $voucher->forceFill(['status' => StockVoucherStatus::Posted, 'decided_by' => $approver->id, 'decided_at' => now(), 'decision_note' => $note])->save();
            $this->post($voucher);
            $this->log($voucher, $approver, 'approved');
        });
        $this->tellRecorder($voucher, 'approved');
        $this->notifyLowStock();

        return $voucher->fresh();
    }

    public function reject(StockVoucher $voucher, User $approver, string $note): StockVoucher
    {
        $this->assertCanDecide($voucher, $approver);
        $voucher->forceFill(['status' => StockVoucherStatus::Rejected, 'decided_by' => $approver->id, 'decided_at' => now(), 'decision_note' => $note])->save();
        $this->log($voucher, $approver, 'rejected');
        $this->tellRecorder($voucher, 'not approved');

        return $voucher->fresh();
    }

    /** The person items were issued to confirms they received them. */
    public function acknowledge(StockVoucher $voucher, User $user): void
    {
        if (! $voucher->awaitsAcknowledgment() || ! $this->mayAcknowledge($voucher, $user)) {
            throw ValidationException::withMessages(['acknowledge' => 'You cannot confirm receipt of this issue.']);
        }
        $voucher->forceFill(['acknowledged_at' => now(), 'acknowledged_by' => $user->id])->save();
        $this->log($voucher, $user, 'acknowledged');
    }

    public function mayAcknowledge(StockVoucher $voucher, User $user): bool
    {
        return $voucher->party_user_id === $user->id || ($voucher->document && $voucher->document->created_by === $user->id);
    }

    public function canDecide(StockVoucher $voucher, User $user): bool
    {
        return $voucher->isPending() && $voucher->recorded_by !== $user->id
            && ($user->isEc() || $voucher->store->approver()?->is($user));
    }

    // ---------------------------------------------------------------- requisitions

    public function canIssue(Document $doc): bool
    {
        return $doc->type === DocumentType::StoreRequisition && $doc->status === DocumentStatus::Approved
            && $doc->store_status?->isOpen();
    }

    /** Per requisition line: what was asked for, issued so far, and still outstanding. @return array<int, array> */
    public function remaining(Document $requisition): array
    {
        $issued = DB::table('stock_voucher_lines')->join('stock_vouchers', 'stock_vouchers.id', '=', 'stock_voucher_lines.stock_voucher_id')
            ->where('stock_vouchers.document_id', $requisition->id)->where('stock_vouchers.kind', StockVoucherKind::Issue->value)
            ->where('stock_vouchers.status', StockVoucherStatus::Posted->value)
            ->groupBy('document_item_id')->selectRaw('document_item_id, sum(quantity) as q')->pluck('q', 'document_item_id');

        $out = [];
        foreach ($requisition->items()->orderBy('line_no')->get() as $line) {
            $requested = (float) $line->quantity;
            $done = (float) ($issued[$line->id] ?? 0);
            $out[$line->id] = [
                'line' => $line, 'description' => $line->description, 'requested' => $requested,
                'issued' => $done, 'remaining' => max(0, round($requested - $done, 2)),
            ];
        }

        return $out;
    }

    /** The catalogue item a requisition line refers to, by its item code or exact name. */
    public function match(DocumentItem $line): ?StockItem
    {
        if ($line->item_code && $item = StockItem::active()->where('code', trim($line->item_code))->first()) {
            return $item;
        }

        return StockItem::active()->where('name', trim($line->description))->first();
    }

    /** Called when a store requisition is finally approved. */
    public function requisitionApproved(Document $doc): void
    {
        $keepers = $this->keepersFor($doc->store);
        if ($keepers->isNotEmpty()) {
            Notification::send($keepers, new OfficeNotice('Store requisition approved: please issue', $doc->reference.' — '.$doc->subject,
                'stores.requisitions.issue', [$doc->id], $doc->reference));
        }
    }

    /** The store's keeper, or every storekeeper when it has none. */
    public function keepersFor(?Store $store): Collection
    {
        if ($store?->keeper && $store->keeper->is_active) {
            return collect([$store->keeper]);
        }

        return User::active()->permission(Roles::MANAGE_STORES)->get();
    }

    public static function qty(float|string|null $q): string
    {
        $q = (float) $q;

        return fmod($q, 1.0) === 0.0 ? number_format($q) : number_format($q, 2);
    }

    // ---------------------------------------------------------------- posting

    /** Writes a voucher's lines into the stock ledger. */
    private function post(StockVoucher $voucher): void
    {
        $voucher->loadMissing(['lines.item', 'store', 'toStore']);
        $total = 0.0;
        foreach ($voucher->lines as $line) {
            $q = (float) $line->quantity;
            if (abs($q) < 0.001) {
                continue;
            }
            $cost = match ($voucher->kind) {
                StockVoucherKind::Opening, StockVoucherKind::Receipt => $this->apply($voucher, $voucher->store, $line->item, $q, (float) $line->unit_cost),
                StockVoucherKind::Return, StockVoucherKind::Count => $this->apply($voucher, $voucher->store, $line->item, $q, null),
                StockVoucherKind::Adjustment => $this->apply($voucher, $voucher->store, $line->item, $q, $q > 0 && $line->unit_cost !== null ? (float) $line->unit_cost : null),
                StockVoucherKind::Issue => $this->apply($voucher, $voucher->store, $line->item, -$q, null),
                StockVoucherKind::Transfer => $this->apply($voucher, $voucher->toStore, $line->item, $q,
                    $this->apply($voucher, $voucher->store, $line->item, -$q, null)),
            };
            $line->forceFill(['unit_cost' => $cost])->save();
            $total += abs($q) * $cost;
        }
        $voucher->forceFill(['total_value' => round($total, 2)])->save();
    }

    /** Moves stock of one item in one store; returns the unit cost used. */
    private function apply(StockVoucher $voucher, Store $store, StockItem $item, float $change, ?float $cost): float
    {
        StockLevel::firstOrCreate(['store_id' => $store->id, 'stock_item_id' => $item->id]);
        $level = StockLevel::where('store_id', $store->id)->where('stock_item_id', $item->id)->lockForUpdate()->first();
        $before = (float) $level->quantity;
        $after = round($before + $change, 2);
        if ($after < 0) {
            throw ValidationException::withMessages(['lines' => "{$store->name} has only ".self::qty($before)." {$item->unit} of {$item->name} ({$item->code})."]);
        }

        $avg = (float) $level->average_cost;
        $used = $cost ?? $avg;
        if ($change > 0 && $cost !== null && $after > 0) {
            $avg = round(($before * $avg + $change * $cost) / $after, 2);
        }
        $level->forceFill(['quantity' => $after, 'average_cost' => $avg])->save();

        StockMovement::create([
            'store_id' => $store->id, 'stock_item_id' => $item->id, 'stock_voucher_id' => $voucher->id,
            'change' => $change, 'balance_after' => $after, 'unit_cost' => $used, 'value_change' => round($change * $used, 2),
            'moved_at' => $voucher->occurred_at,
        ]);

        $reorder = (float) $item->reorder_level;
        if ($change < 0 && $reorder > 0 && $before > $reorder && $after <= $reorder) {
            $this->fellLow[] = [$store, $item, $after];
        }

        return $used;
    }

    // ---------------------------------------------------------------- helpers

    private function newVoucher(StockVoucherKind $kind, Store $store, array $data, User $by): StockVoucher
    {
        $voucher = new StockVoucher(array_intersect_key($data, array_flip((new StockVoucher)->getFillable())));
        $voucher->forceFill([
            'number' => ReferenceNumber::storeVoucher($kind),
            'kind' => $kind,
            'store_id' => $store->id,
            'recorded_by' => $by->id,
            'occurred_at' => $data['occurred_at'] ?? now(),
        ]);

        return $voucher;
    }

    private function cleanLines(array $lines, bool $signed): array
    {
        $out = [];
        foreach ($lines as $line) {
            if (empty($line['stock_item_id']) && ($line['quantity'] ?? '') === '') {
                continue;
            }
            $item = StockItem::active()->find($line['stock_item_id'] ?? 0);
            if (! $item) {
                throw ValidationException::withMessages(['lines' => 'Choose an item from the catalogue on every line.']);
            }
            $qty = round((float) ($line['quantity'] ?? 0), 2);
            if ($signed ? $qty == 0 : $qty <= 0) {
                throw ValidationException::withMessages(['lines' => $signed ? "Enter how much {$item->name} to add (+) or remove (-)." : "Enter a quantity for {$item->name}."]);
            }
            $cost = ($line['unit_cost'] ?? '') === '' ? null : round((float) $line['unit_cost'], 2);
            if ($cost !== null && $cost < 0) {
                throw ValidationException::withMessages(['lines' => 'Unit costs cannot be negative.']);
            }
            $out[] = ['stock_item_id' => $item->id, 'quantity' => $qty, 'unit_cost' => $cost, 'note' => trim((string) ($line['note'] ?? '')) ?: null];
        }
        if (! $out) {
            throw ValidationException::withMessages(['lines' => 'Add at least one item.']);
        }

        return $out;
    }

    private function assertCanDecide(StockVoucher $voucher, User $user): void
    {
        if (! $voucher->isPending()) {
            throw ValidationException::withMessages(['decision' => 'This voucher has already been decided.']);
        }
        if ($voucher->recorded_by === $user->id) {
            throw ValidationException::withMessages(['decision' => 'Someone other than the person who recorded it must approve it.']);
        }
        if (! $this->canDecide($voucher, $user)) {
            throw ValidationException::withMessages(['decision' => 'Only the Director over this store, or the EC, can approve it.']);
        }
    }

    private function askForApproval(StockVoucher $voucher): void
    {
        $approver = $voucher->store->approver();
        if ($approver && $approver->id !== $voucher->recorded_by) {
            Notification::send($approver, new OfficeNotice($voucher->kind->label().' waiting for your approval',
                $voucher->number.' at '.$voucher->store->name.' (recorded by '.$voucher->recorder->name.').', 'stores.vouchers.show', [$voucher->id], $voucher->number));
        }
    }

    private function tellRecorder(StockVoucher $voucher, string $outcome): void
    {
        if ($voucher->recorder && $voucher->recorder->is_active) {
            Notification::send($voucher->recorder, new OfficeNotice($voucher->kind->label().' '.$outcome,
                $voucher->number.($voucher->decision_note ? ': '.$voucher->decision_note : ''), 'stores.vouchers.show', [$voucher->id], $voucher->number));
        }
    }

    private function notifyLowStock(): void
    {
        foreach ($this->fellLow as [$store, $item, $after]) {
            $keepers = $this->keepersFor($store);
            if ($keepers->isNotEmpty()) {
                Notification::send($keepers, new OfficeNotice('Low stock: '.$item->name,
                    "{$store->name} has ".self::qty($after)." {$item->unit} left (reorder level ".self::qty($item->reorder_level).').',
                    'stores.items.show', [$item->id], $item->code));
            }
        }
        $this->fellLow = [];
    }

    private function log(StockVoucher $voucher, User $by, string $event): void
    {
        activity('stores')->causedBy($by)->performedOn($voucher)->event('voucher_'.$event)
            ->withProperties(array_filter(['number' => $voucher->number, 'kind' => $voucher->kind->value, 'store' => $voucher->store?->code,
                'requisition' => $voucher->document?->reference, 'ip' => request()?->ip()]))
            ->log(ucfirst($event).' '.strtolower($voucher->kind->label()).' '.$voucher->number);
    }
}
