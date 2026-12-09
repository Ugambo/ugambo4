<?php

namespace App\Services\Finance;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\MovementAction;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Document;
use App\Models\Payment;
use App\Models\User;
use App\Models\VoucherAuditCheck;
use App\Notifications\OfficeNotice;
use App\Services\DocumentWorkflow;
use App\Services\InternalAudit\VoucherCheckService;
use App\Support\Attachments;
use App\Support\ReferenceNumber;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Payment of approved vouchers. When a voucher is finally approved it waits for
 * Finance & Accounts; Finance pays it outside the e-Office (bank transfer,
 * treasury e-payment, cheque) and records the payment here, with what was
 * deducted at source. Every step is minuted on the voucher and logged.
 */
class PaymentService
{
    public function __construct(private DocumentWorkflow $workflow) {}

    /**
     * Called when a payment voucher is finally approved: Finance is told to pay it, unless Internal
     * Audit checks vouchers before payment, in which case Finance is told once Audit passes it.
     */
    public function voucherApproved(Document $voucher): void
    {
        if (! app(VoucherCheckService::class)->onApproved($voucher)) {
            $this->tellFinance($voucher);
        }
    }

    public function tellFinance(Document $voucher): void
    {
        $to = $this->accountants()->reject(fn (User $u) => $u->id === $voucher->created_by);
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice('Payment voucher approved: please pay',
                $voucher->reference.' — '.($voucher->meta['payee_name'] ?? '').', '.BudgetService::naira($voucher->total_amount),
                'finance.payments.create', [$voucher->id], $voucher->reference));
        }
    }

    /** What is still to be paid on a voucher. */
    public function outstanding(Document $voucher): float
    {
        return round(max(0, (float) $voucher->total_amount - (float) $voucher->payments()->standing()->sum('gross_amount')), 2);
    }

    public function mayRecord(User $user, Document $voucher): bool
    {
        return $user->can(Roles::MANAGE_FINANCE) && $voucher->type === DocumentType::Voucher
            && $voucher->status === DocumentStatus::Approved && (bool) $voucher->pay_status?->isOpen()
            && $voucher->created_by !== $user->id && ! VoucherCheckService::holds($voucher);
    }

    /**
     * Records a payment made against the voucher.
     *
     * @param  array{paid_on: string, method: string, source_account?: ?string, transaction_reference?: ?string, gross_amount: mixed, wht?: mixed, vat?: mixed, stamp_duty?: mixed, other_deductions?: mixed, note?: ?string}  $data
     */
    public function record(Document $voucher, array $data, User $by, ?array $files = null): Payment
    {
        if (! $this->mayRecord($by, $voucher)) {
            throw new AuthorizationException(match (true) {
                $voucher->created_by === $by->id => 'You raised this voucher, so another Finance officer records its payment.',
                VoucherCheckService::holds($voucher) => 'Internal Audit has not yet passed this voucher for payment.',
                default => 'This voucher is not waiting for payment.',
            });
        }
        $gross = round((float) $data['gross_amount'], 2);
        $deductions = ['wht' => 0.0, 'vat' => 0.0, 'stamp_duty' => 0.0, 'other_deductions' => 0.0];
        foreach ($deductions as $k => $v) {
            $deductions[$k] = round((float) ($data[$k] ?? 0), 2);
        }
        $outstanding = $this->outstanding($voucher);
        $paidOn = CarbonImmutable::parse($data['paid_on']);
        $errors = [];
        if ($gross <= 0) {
            $errors['gross_amount'] = 'Enter the amount paid.';
        } elseif ($gross > $outstanding + 0.004) {
            $errors['gross_amount'] = 'Only '.BudgetService::naira($outstanding).' is still to be paid on this voucher.';
        }
        if (array_sum($deductions) > $gross + 0.004) {
            $errors['wht'] = 'The deductions are more than the amount paid.';
        }
        if ($paidOn->isAfter(now()->endOfDay())) {
            $errors['paid_on'] = 'The payment date cannot be in the future.';
        } elseif ($voucher->approved_at && $paidOn->lt($voucher->approved_at->copy()->startOfDay())) {
            $errors['paid_on'] = 'The voucher was approved on '.$voucher->approved_at->format('j M Y').'; it cannot have been paid before that.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $method = PaymentMethod::from($data['method']);
        $meta = (array) $voucher->meta;

        $payment = DB::transaction(function () use ($voucher, $data, $by, $files, $gross, $deductions, $paidOn, $method, $meta) {
            $payment = Payment::create([
                'number' => ReferenceNumber::payment(), 'document_id' => $voucher->id, 'budget_line_id' => $voucher->budget_line_id,
                'paid_on' => $paidOn->toDateString(), 'method' => $method,
                'source_account' => $data['source_account'] ?? null, 'transaction_reference' => $data['transaction_reference'] ?? null,
                'payee_name' => $meta['payee_name'] ?? 'Payee', 'payee_bank' => $meta['payee_bank'] ?? null, 'payee_account' => $meta['payee_account'] ?? null,
                'gross_amount' => $gross, ...$deductions, 'net_amount' => round($gross - array_sum($deductions), 2),
                'note' => $data['note'] ?? null, 'recorded_by' => $by->id,
            ]);
            Attachments::storeMany($files, $payment, $by, 'payment_advice');
            $this->syncStatus($voucher);

            $parts = array_filter(['WHT' => $deductions['wht'], 'VAT' => $deductions['vat'], 'stamp duty' => $deductions['stamp_duty'], 'other' => $deductions['other_deductions']]);
            $minute = 'Paid '.BudgetService::naira($gross).' on '.$paidOn->format('j M Y').' by '.strtolower($method->label())
                .($payment->transaction_reference ? ', '.$method->referenceLabel().' '.$payment->transaction_reference : '')
                .($parts ? '; deducted '.collect($parts)->map(fn ($v, $k) => $k.' '.BudgetService::naira($v))->join(', ').'; net '.BudgetService::naira($payment->net_amount) : '')
                .'. Payment '.$payment->number.'.'
                .($voucher->pay_status === PaymentStatus::PartPaid ? ' Still to pay: '.BudgetService::naira($this->outstanding($voucher)).'.' : '');
            $this->workflow->recordFinance($voucher, $by, MovementAction::Paid, $minute);
            $this->log($by, $payment, 'payment_recorded', 'Recorded payment '.$payment->number.' for '.$voucher->reference);

            return $payment;
        });
        $this->tell($voucher, 'Payment made: '.$voucher->subject, $payment->number.': '.BudgetService::naira($payment->net_amount).' paid to '.$payment->payee_name.'.');

        return $payment;
    }

    /** A payment recorded in error is reversed (never deleted); the voucher waits for payment again. */
    public function reverse(Payment $payment, string $reason, User $by): Payment
    {
        if (! $by->can(Roles::MANAGE_FINANCE) || $payment->isReversed()) {
            throw new AuthorizationException('Only Finance reverses a payment, and only once.');
        }
        $voucher = $payment->voucher;
        DB::transaction(function () use ($payment, $reason, $by, $voucher) {
            $payment->forceFill(['reversed_at' => now(), 'reversed_by' => $by->id, 'reversal_reason' => $reason])->save();
            $this->syncStatus($voucher, reopen: true);
            $this->workflow->recordFinance($voucher, $by, MovementAction::PaymentReversed, 'Payment '.$payment->number.' ('.BudgetService::naira($payment->gross_amount).') reversed: '.$reason);
            $this->log($by, $payment, 'payment_reversed', 'Reversed payment '.$payment->number, ['reason' => $reason]);
        });

        return $payment;
    }

    /** Finance closes a voucher for payment: nothing more will be paid on it (e.g. withdrawn, or paid in part only). */
    public function close(Document $voucher, string $reason, User $by): void
    {
        if (! $by->can(Roles::MANAGE_FINANCE) || ! $voucher->pay_status?->isOpen()) {
            throw new AuthorizationException('Only Finance closes a voucher that is waiting for payment.');
        }
        $outstanding = $this->outstanding($voucher);
        DB::transaction(function () use ($voucher, $reason, $by, $outstanding) {
            $voucher->forceFill(['pay_status' => PaymentStatus::Closed])->save();
            $this->workflow->recordFinance($voucher, $by, MovementAction::PaymentClosed, 'Closed for payment; '.BudgetService::naira($outstanding).' will not be paid: '.$reason);
            activity('finance')->causedBy($by)->performedOn($voucher)->event('voucher_closed')
                ->withProperties(['reference' => $voucher->reference, 'unpaid' => $outstanding, 'reason' => $reason])->log('Closed voucher '.$voucher->reference.' for payment');
        });
        $this->tell($voucher, 'Voucher closed for payment: '.$voucher->subject, $reason);
    }

    /** Approved vouchers waiting for payment (oldest first), less those Internal Audit still holds. */
    public function queue(): Collection
    {
        return Document::where('type', DocumentType::Voucher->value)->whereIn('pay_status', [PaymentStatus::Awaiting->value, PaymentStatus::PartPaid->value])
            ->whereNotIn('id', VoucherAuditCheck::where('status', '!=', 'passed')->select('document_id'))
            ->with('directorate', 'creator', 'budgetLine')->withSum(['payments as paid_sum' => fn ($q) => $q->whereNull('reversed_at')], 'gross_amount')
            ->orderBy('approved_at')->get();
    }

    private function syncStatus(Document $voucher, bool $reopen = false): void
    {
        if ($voucher->pay_status === PaymentStatus::Closed && ! $reopen) {
            return;
        }
        $paid = (float) $voucher->payments()->standing()->sum('gross_amount');
        $voucher->forceFill(['pay_status' => $paid >= (float) $voucher->total_amount - 0.004 ? PaymentStatus::Paid
            : ($paid > 0 ? PaymentStatus::PartPaid : PaymentStatus::Awaiting)])->save();
    }

    /** @return Collection<int, User> */
    private function accountants(): Collection
    {
        return User::active()->permission(Roles::MANAGE_FINANCE)->get();
    }

    private function tell(Document $voucher, string $headline, string $detail): void
    {
        $to = collect([$voucher->creator, $voucher->finalApprover])->filter(fn ($u) => $u?->is_active)->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, 'documents.show', [$voucher->id], $voucher->reference));
        }
    }

    private function log(User $by, Payment $payment, string $event, string $text, array $props = []): void
    {
        activity('finance')->causedBy($by)->performedOn($payment)->event($event)
            ->withProperties(['number' => $payment->number, 'voucher' => $payment->voucher?->reference, 'gross' => (string) $payment->gross_amount, 'ip' => request()?->ip()] + $props)
            ->log($text);
    }
}
