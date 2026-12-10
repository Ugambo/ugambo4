<?php

namespace App\Services\Procurement;

use App\Enums\ProcurementKind;
use App\Enums\PurchaseRequestStatus;
use App\Models\BudgetLine;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Finance\BudgetService;
use App\Support\Attachments;
use App\Support\ProcurementAccess;
use App\Support\ReferenceNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Purchase requests, from the unit's request to the award. The head of the unit recommends; the
 * Director, the ED or the EC approves by amount, seeing what is left on the budget line; Procurement
 * checks whether Stores can supply it, records quotations from registered suppliers, and a manager
 * awards. An award above the approved sum goes back for approval before the order is issued.
 */
class PurchaseRequestService
{
    use Concerns;

    public function __construct(private BudgetService $budget, private PurchaseOrderService $orders) {}

    /**
     * @param  array{kind: string, title: string, justification: string, budget_line_id?: ?int, needed_by?: ?string}  $data
     * @param  array<int, array{description: string, unit?: ?string, quantity: float|string, estimated_unit_cost: float|string}>  $lines
     */
    public function raise(array $data, array $lines, User $by, ?array $files = null): PurchaseRequest
    {
        $dir = $by->directorate;
        if (! $dir) {
            throw ValidationException::withMessages(['title' => 'Your account is not posted to a department, so a request cannot be charged to one. Ask HR to post you.']);
        }
        $lines = $this->cleanLines($lines);
        $lineId = (int) ($data['budget_line_id'] ?? 0);
        if (! $lineId && BudgetLine::active()->exists()) {
            throw ValidationException::withMessages(['budget_line_id' => 'Choose the budget line this purchase is charged to.']);
        }
        if ($lineId && ! BudgetLine::active()->forDirectorate($dir->id)->whereKey($lineId)->exists()) {
            throw ValidationException::withMessages(['budget_line_id' => 'That budget line belongs to another department.']);
        }
        $recommender = ProcurementAccess::recommenderFor($by);
        $pr = DB::transaction(function () use ($data, $lines, $by, $files, $dir, $lineId, $recommender) {
            $pr = PurchaseRequest::create([
                'number' => ReferenceNumber::purchaseRequest($dir->abbreviation), 'kind' => ProcurementKind::from($data['kind']), 'title' => $data['title'],
                'justification' => $data['justification'], 'directorate_id' => $dir->id, 'department_id' => $by->department_id, 'requested_by' => $by->id,
                'budget_line_id' => $lineId ?: null, 'needed_by' => $data['needed_by'] ?? null, 'estimated_total' => collect($lines)->sum('amount'),
                'status' => PurchaseRequestStatus::Recommendation, 'recommender_id' => $recommender?->id,
            ]);
            foreach ($lines as $i => $line) {
                $pr->lines()->create($line + ['line_no' => $i + 1]);
            }
            Attachments::storeMany($files, $pr, $by, 'request');
            $this->event($pr, $by, 'Request raised for '.BudgetService::naira($pr->estimated_total).'.');

            return $pr;
        });
        $this->log($pr, $by, 'request_raised', 'Raised purchase request '.$pr->number.': '.$pr->title);
        if ($recommender) {
            $this->tell([$recommender], $by, 'Purchase request to recommend: '.$pr->title, $by->name.', '.BudgetService::naira($pr->estimated_total).'.',
                'procurement.requests.show', [$pr->id], $pr->number);
        } else {
            $this->toApproval($pr, $by);
        }

        return $pr->fresh();
    }

    public function recommend(PurchaseRequest $pr, ?string $note, User $by): void
    {
        if (! ProcurementAccess::canRecommend($by, $pr)) {
            throw new AuthorizationException('The head of the unit recommends this request.');
        }
        $pr->forceFill(['recommended_at' => now(), 'recommender_id' => $pr->recommender_id ?? $by->id])->save();
        $this->event($pr, $by, 'Recommended'.($note ? ': '.$note : '.'));
        $this->toApproval($pr, $by);
    }

    /** Sends the request to whoever approves its sum. */
    private function toApproval(PurchaseRequest $pr, User $by): void
    {
        [$level, $approver] = ProcurementAccess::approverFor($pr->directorate, (float) $pr->estimated_total, $pr->requester);
        $pr->forceFill(['status' => PurchaseRequestStatus::Approval, 'approval_level' => $level, 'approver_id' => $approver?->id])->save();
        $this->event($pr, $by, 'Sent for approval to '.($approver?->name ?? PurchaseRequest::levelLabel($level)).'.');
        $this->tell([$approver], $by, 'Purchase request for approval: '.$pr->title,
            $pr->directorate->name.', '.BudgetService::naira($pr->estimated_total).'.', 'procurement.requests.show', [$pr->id], $pr->number);
    }

    /** What is left on the request's budget line this year, and whether the request is more than that. */
    public function budgetCheck(PurchaseRequest $pr, ?float $amount = null): ?array
    {
        if (! $pr->budgetLine) {
            return null;
        }
        $amount ??= (float) $pr->estimated_total;
        $available = (float) $this->budget->line($pr->budgetLine, (int) now()->format('Y'))['available'];

        return ['line' => $pr->budgetLine->label(), 'available' => $available, 'amount' => $amount, 'exceeds' => $amount > $available + 0.005];
    }

    public function approve(PurchaseRequest $pr, ?string $note, User $by): void
    {
        if ($pr->status !== PurchaseRequestStatus::Approval || ! ProcurementAccess::canApprove($by, $pr)) {
            throw new AuthorizationException('This request is not waiting for your approval.');
        }
        $check = $this->budgetCheck($pr);
        if ($check && $check['exceeds'] && Setting::get('budget_control', 'warn') === 'block') {
            throw ValidationException::withMessages(['note' => 'The request is more than what is left on '.$check['line'].' ('.BudgetService::naira($check['available']).'). Ask Finance about the budget first.']);
        }
        $pr->forceFill(['status' => PurchaseRequestStatus::NeedsCheck, 'approved_by' => $by->id, 'approved_at' => now(), 'approved_amount' => $pr->estimated_total])->save();
        $this->event($pr, $by, 'Approved for '.BudgetService::naira($pr->estimated_total)
            .($check && $check['exceeds'] ? ', above what was left on the budget line ('.BudgetService::naira($check['available']).')' : '').($note ? ': '.$note : '.'));
        $this->log($pr, $by, 'request_approved', 'Approved purchase request '.$pr->number);
        $this->tell([$pr->requester], $by, 'Purchase request approved: '.$pr->title, 'It is now with Procurement.', 'procurement.requests.show', [$pr->id], $pr->number);
        $this->tell(ProcurementAccess::officers(), $by, 'Approved purchase request: '.$pr->title,
            $pr->directorate->name.', '.BudgetService::naira($pr->estimated_total).'. Check whether Stores can supply it, then collect quotations.',
            'procurement.requests.show', [$pr->id], $pr->number);
    }

    /** Not recommended, or not approved. */
    public function reject(PurchaseRequest $pr, string $note, User $by): void
    {
        $may = ProcurementAccess::canRecommend($by, $pr) || ($pr->status === PurchaseRequestStatus::Approval && ProcurementAccess::canApprove($by, $pr));
        if (! $may) {
            throw new AuthorizationException('This request is not waiting for your decision.');
        }
        $pr->forceFill(['status' => PurchaseRequestStatus::Rejected, 'closed_at' => now()])->save();
        $this->event($pr, $by, 'Not '.($pr->recommended_at || ! $pr->recommender_id ? 'approved' : 'recommended').': '.$note);
        $this->log($pr, $by, 'request_rejected', 'Did not approve purchase request '.$pr->number);
        $this->tell([$pr->requester], $by, 'Purchase request not approved: '.$pr->title, $by->name.': '.$note, 'procurement.requests.show', [$pr->id], $pr->number);
    }

    /** The requester, or Procurement, withdraws a request before an order is issued. */
    public function cancel(PurchaseRequest $pr, string $note, User $by): void
    {
        if ($pr->requested_by !== $by->id && ! ProcurementAccess::isManager($by)) {
            throw new AuthorizationException('Only the officer who raised the request, or the head of Procurement, withdraws it.');
        }
        if (! $pr->status->isOpen() || $pr->status === PurchaseRequestStatus::Ordered) {
            throw ValidationException::withMessages(['note' => $pr->status === PurchaseRequestStatus::Ordered
                ? 'An order has been issued. The head of Procurement cancels the order first.' : 'This request is already closed.']);
        }
        $pr->forceFill(['status' => PurchaseRequestStatus::Cancelled, 'closed_at' => now()])->save();
        $this->event($pr, $by, 'Withdrawn: '.$note);
        $this->log($pr, $by, 'request_cancelled', 'Withdrew purchase request '.$pr->number);
        $this->tell(array_merge([$pr->requester, $pr->approver], $pr->approved_at ? ProcurementAccess::officers()->all() : []), $by,
            'Purchase request withdrawn: '.$pr->title, $note, 'procurement.requests.show', [$pr->id], $pr->number);
    }

    public function comment(PurchaseRequest $pr, string $body, ?array $files, User $by): void
    {
        if (! ProcurementAccess::canSeeRequest($by, $pr)) {
            throw new AuthorizationException('You cannot write on this request.');
        }
        DB::transaction(function () use ($pr, $body, $files, $by) {
            $this->event($pr, $by, $body.($files ? ' ('.count($files).' paper(s) attached)' : ''), 'comment');
            Attachments::storeMany($files, $pr, $by, 'comment');
        });
        $to = [$pr->requester, $pr->status === PurchaseRequestStatus::Recommendation ? $pr->recommender : null,
            in_array($pr->status, [PurchaseRequestStatus::Approval, PurchaseRequestStatus::AwardReview], true) ? $pr->approver : null];
        if ($pr->approved_at) {
            $to = array_merge($to, ProcurementAccess::officers()->all());
        }
        $this->tell($to, $by, 'On purchase request '.$pr->number, $by->name.': '.Str::limit($body, 200), 'procurement.requests.show', [$pr->id], $pr->number);
    }

    // Procurement

    /** Procurement checks whether Stores holds what is asked for: supplied from Store (closed), or to be bought. */
    public function check(PurchaseRequest $pr, string $outcome, ?string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($pr->status !== PurchaseRequestStatus::NeedsCheck) {
            throw ValidationException::withMessages(['outcome' => 'This request is not waiting for the needs check.']);
        }
        if ($outcome === 'store') {
            if (! $note) {
                throw ValidationException::withMessages(['note' => 'Say what Stores holds and how the unit gets it (for example a store requisition).']);
            }
            $pr->forceFill(['status' => PurchaseRequestStatus::FromStore, 'checked_by' => $by->id, 'checked_at' => now(), 'closed_at' => now()])->save();
            $this->event($pr, $by, 'Closed: Stores can supply it. '.$note);
            $this->tell([$pr->requester, $pr->recommender], $by, 'Purchase request '.$pr->number.': supplied from Store', $note, 'procurement.requests.show', [$pr->id], $pr->number);
        } else {
            $pr->forceFill(['status' => PurchaseRequestStatus::Sourcing, 'checked_by' => $by->id, 'checked_at' => now()])->save();
            $this->event($pr, $by, 'Needs checked: not held in Store; quotations to be collected'.($note ? '. '.$note : '.'));
            $this->tell([$pr->requester], $by, 'Purchase request '.$pr->number.': quotations being collected', 'Procurement is asking suppliers for quotations.',
                'procurement.requests.show', [$pr->id], $pr->number);
        }
        $this->log($pr, $by, 'request_checked', 'Needs check on '.$pr->number.': '.($outcome === 'store' ? 'supplied from Store' : 'to be bought'));
    }

    /**
     * @param  array{supplier_id: int, reference?: ?string, quoted_on: string, prices: array<int|string, float|string|null>, delivery_days?: ?int, notes?: ?string}  $data
     */
    public function addQuotation(PurchaseRequest $pr, array $data, User $by, ?array $files = null): Quotation
    {
        $this->mustBeOfficer($by);
        if ($pr->status !== PurchaseRequestStatus::Sourcing) {
            throw ValidationException::withMessages(['supplier_id' => 'Quotations are recorded while the request is being sourced.']);
        }
        $supplier = Supplier::findOrFail($data['supplier_id']);
        if (! $supplier->isActive()) {
            throw ValidationException::withMessages(['supplier_id' => $supplier->name.' is '.strtolower($supplier->status->label()).'. Quotations are taken only from active suppliers.']);
        }
        if ($pr->quotations()->where('supplier_id', $supplier->id)->exists()) {
            throw ValidationException::withMessages(['supplier_id' => 'A quotation from '.$supplier->name.' is already recorded. Remove it first to record it again.']);
        }
        $prices = [];
        $total = 0.0;
        foreach ($pr->lines as $line) {
            $price = $data['prices'][$line->id] ?? $data['prices'][(string) $line->id] ?? null;
            if ($price === null || $price === '' || ! is_numeric($price) || (float) $price < 0) {
                throw ValidationException::withMessages(['prices.'.$line->id => 'Enter the unit price quoted for '.$line->description.'.']);
            }
            $prices[$line->id] = round((float) $price, 2);
            $total += round((float) $line->quantity * (float) $price, 2);
        }
        $quotation = DB::transaction(function () use ($pr, $data, $by, $files, $supplier, $prices, $total) {
            $q = $pr->quotations()->create([
                'supplier_id' => $supplier->id, 'reference' => $data['reference'] ?? null, 'quoted_on' => $data['quoted_on'], 'prices' => $prices,
                'total' => $total, 'delivery_days' => $data['delivery_days'] ?? null, 'notes' => $data['notes'] ?? null, 'recorded_by' => $by->id,
            ]);
            Attachments::storeMany($files, $q, $by, 'quotation');
            $this->event($pr, $by, 'Quotation recorded from '.$supplier->name.': '.BudgetService::naira($total).'.');

            return $q;
        });

        return $quotation;
    }

    public function removeQuotation(Quotation $quotation, User $by): void
    {
        $this->mustBeOfficer($by);
        $pr = $quotation->request;
        if ($pr->status !== PurchaseRequestStatus::Sourcing) {
            throw ValidationException::withMessages(['supplier_id' => 'Quotations can be removed only while the request is being sourced.']);
        }
        $this->event($pr, $by, 'Quotation from '.$quotation->supplier->name.' removed.');
        $quotation->attachments()->get()->each->delete();
        $quotation->delete();
    }

    /**
     * A manager awards to one quotation. With fewer quotations than the setting asks for, or not to the lowest, the
     * reason must be given. Within the approved sum the order is issued at once; above it, the award goes for approval.
     */
    public function award(PurchaseRequest $pr, int $quotationId, ?string $note, User $by): void
    {
        if (! ProcurementAccess::isManager($by)) {
            throw new AuthorizationException('The head of Procurement awards.');
        }
        if ($pr->status !== PurchaseRequestStatus::Sourcing) {
            throw ValidationException::withMessages(['quotation_id' => 'This request is not being sourced.']);
        }
        $quotation = $pr->quotations()->with('supplier')->findOrFail($quotationId);
        $count = $pr->quotations()->count();
        $min = (int) Setting::get('procurement_min_quotations', 3);
        $lowest = (float) $pr->quotations()->min('total');
        if (! $note && $count < $min) {
            throw ValidationException::withMessages(['note' => 'Only '.$count.' of the '.$min.' quotations needed. Give the reason (for example a sole supplier or an emergency).']);
        }
        if (! $note && (float) $quotation->total > $lowest + 0.005) {
            throw ValidationException::withMessages(['note' => 'This is not the lowest quotation. Say why it is chosen.']);
        }
        if (! $quotation->supplier->isActive()) {
            throw ValidationException::withMessages(['quotation_id' => $quotation->supplier->name.' is no longer active.']);
        }
        $pr->forceFill(['awarded_quotation_id' => $quotation->id, 'award_note' => $note, 'awarded_by' => $by->id, 'awarded_at' => now()])->save();
        $this->event($pr, $by, 'Awarded to '.$quotation->supplier->name.' for '.BudgetService::naira($quotation->total).($note ? ': '.$note : '.'));
        $this->log($pr, $by, 'request_awarded', 'Awarded '.$pr->number.' to '.$quotation->supplier->name);

        if ((float) $quotation->total > (float) $pr->approved_amount + 0.005) {
            [$level, $approver] = ProcurementAccess::approverFor($pr->directorate, (float) $quotation->total, $pr->requester);
            $pr->forceFill(['status' => PurchaseRequestStatus::AwardReview, 'approval_level' => $level, 'approver_id' => $approver?->id])->save();
            $this->event($pr, $by, 'The award is above the approved '.BudgetService::naira($pr->approved_amount).'; sent for approval to '
                .($approver?->name ?? PurchaseRequest::levelLabel($level)).'.');
            $this->tell([$approver], $by, 'Award above the approved sum: '.$pr->title,
                BudgetService::naira($quotation->total).' against '.BudgetService::naira($pr->approved_amount).' approved.', 'procurement.requests.show', [$pr->id], $pr->number);

            return;
        }
        $this->orders->issue($pr->fresh(), $by);
    }

    /** The approver accepts an award above the approved sum; the order is issued. */
    public function approveAward(PurchaseRequest $pr, ?string $note, User $by): void
    {
        if ($pr->status !== PurchaseRequestStatus::AwardReview || ! ProcurementAccess::canApprove($by, $pr)) {
            throw new AuthorizationException('This award is not waiting for your approval.');
        }
        $amount = (float) $pr->awardedQuotation->total;
        $check = $this->budgetCheck($pr, $amount);
        if ($check && $check['exceeds'] && Setting::get('budget_control', 'warn') === 'block') {
            throw ValidationException::withMessages(['note' => 'The award is more than what is left on '.$check['line'].' ('.BudgetService::naira($check['available']).').']);
        }
        $pr->forceFill(['approved_amount' => $amount, 'approved_by' => $by->id, 'approved_at' => now()])->save();
        $this->event($pr, $by, 'Award approved for '.BudgetService::naira($amount).($note ? ': '.$note : '.'));
        $this->log($pr, $by, 'award_approved', 'Approved the award on '.$pr->number);
        $this->orders->issue($pr->fresh(), $by);
    }

    /** The approver does not accept the award: back to Procurement to award again or source afresh. */
    public function rejectAward(PurchaseRequest $pr, string $note, User $by): void
    {
        if ($pr->status !== PurchaseRequestStatus::AwardReview || ! ProcurementAccess::canApprove($by, $pr)) {
            throw new AuthorizationException('This award is not waiting for your approval.');
        }
        $pr->forceFill(['status' => PurchaseRequestStatus::Sourcing, 'awarded_quotation_id' => null, 'awarded_by' => null, 'awarded_at' => null, 'award_note' => null])->save();
        $this->event($pr, $by, 'Award not approved: '.$note);
        $this->tell(ProcurementAccess::officers(), $by, 'Award not approved: '.$pr->title, $by->name.': '.$note, 'procurement.requests.show', [$pr->id], $pr->number);
    }

    /** @return array<int, array{description: string, unit: ?string, quantity: float, estimated_unit_cost: float, amount: float}> */
    private function cleanLines(array $lines): array
    {
        $clean = [];
        foreach ($lines as $line) {
            $desc = trim((string) ($line['description'] ?? ''));
            if ($desc === '') {
                continue;
            }
            $qty = (float) ($line['quantity'] ?? 0);
            $cost = (float) ($line['estimated_unit_cost'] ?? 0);
            if ($qty <= 0 || $cost < 0) {
                throw ValidationException::withMessages(['lines' => 'Every line needs a quantity and an estimated unit cost.']);
            }
            $clean[] = ['description' => Str::limit($desc, 250, ''), 'unit' => ($u = trim((string) ($line['unit'] ?? ''))) !== '' ? Str::limit($u, 30, '') : null,
                'quantity' => round($qty, 2), 'estimated_unit_cost' => round($cost, 2), 'amount' => round($qty * $cost, 2)];
        }
        if (! $clean) {
            throw ValidationException::withMessages(['lines' => 'Add at least one item.']);
        }
        if (collect($clean)->sum('amount') <= 0) {
            throw ValidationException::withMessages(['lines' => 'Give an estimate of the cost.']);
        }

        return $clean;
    }

    private function mustBeOfficer(User $by): void
    {
        if (! ProcurementAccess::isOfficer($by)) {
            throw new AuthorizationException('Only Procurement does this.');
        }
    }
}
