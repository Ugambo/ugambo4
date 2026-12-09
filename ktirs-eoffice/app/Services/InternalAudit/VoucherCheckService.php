<?php

namespace App\Services\InternalAudit;

use App\Enums\MovementAction;
use App\Models\Document;
use App\Models\Setting;
use App\Models\User;
use App\Models\VoucherAuditCheck;
use App\Notifications\OfficeNotice;
use App\Services\DocumentWorkflow;
use App\Services\Finance\BudgetService;
use App\Services\Finance\PaymentService;
use App\Support\InternalAuditAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Internal Audit's check of payment vouchers before payment (when the setting is on). A finally
 * approved voucher waits for Audit; an auditor passes it, and only then is Finance told to pay; or
 * queries it, which sends an audit query to the department that raised it. Once the query is
 * answered the auditor passes the voucher (or keeps it held). Each step is minuted on the voucher.
 */
class VoucherCheckService
{
    use Concerns;

    public function __construct(private DocumentWorkflow $workflow) {}

    public static function enabled(): bool
    {
        return (string) Setting::get('internal_audit_voucher_check', '0') === '1';
    }

    /** Whether Internal Audit's check stops the voucher being paid for now. */
    public static function holds(Document $voucher): bool
    {
        $check = VoucherAuditCheck::where('document_id', $voucher->id)->first();

        return $check !== null && ! $check->isPassed();
    }

    /** Called on final approval; true when the voucher now waits for Audit (so Finance is not told yet). */
    public function onApproved(Document $voucher): bool
    {
        if (! self::enabled()) {
            return false;
        }
        VoucherAuditCheck::firstOrCreate(['document_id' => $voucher->id], ['status' => 'pending']);
        $headline = 'Payment voucher to check before payment';
        $detail = $voucher->reference.': '.($voucher->meta['payee_name'] ?? '').', '.BudgetService::naira($voucher->total_amount).'.';
        $team = InternalAuditAccess::team()->reject(fn (User $u) => $u->id === $voucher->created_by);
        if ($team->isNotEmpty()) {
            Notification::send($team, new OfficeNotice($headline, $detail, 'internal-audit.vouchers.index', [], $voucher->reference));
        }

        return true;
    }

    public function pass(VoucherAuditCheck $check, ?string $note, User $by): void
    {
        $this->mustAudit($by, $check);
        if ($check->isPassed()) {
            throw ValidationException::withMessages(['note' => 'This voucher has already been passed.']);
        }
        if ($check->auditQuery && $check->auditQuery->status->isOpen()) {
            throw ValidationException::withMessages(['note' => 'Close the audit query '.$check->auditQuery->number.' first.']);
        }
        DB::transaction(function () use ($check, $note, $by) {
            $check->forceFill(['status' => 'passed', 'note' => $note, 'checked_by' => $by->id, 'checked_at' => now()])->save();
            $this->workflow->recordFinance($check->voucher, $by, MovementAction::Commented, 'Internal Audit: passed for payment.'.($note ? ' '.$note : ''));
        });
        activity('internal_audit')->causedBy($by)->performedOn($check->voucher)->event('voucher_passed')->log('Passed voucher '.$check->voucher->reference.' for payment');
        app(PaymentService::class)->tellFinance($check->voucher);
    }

    /** Hold the voucher and query the department that raised it. */
    public function query(VoucherAuditCheck $check, string $subject, string $details, User $by): void
    {
        $this->mustAudit($by, $check);
        if ($check->status !== 'pending') {
            throw ValidationException::withMessages(['details' => $check->isPassed() ? 'This voucher has already been passed.' : 'This voucher is already queried.']);
        }
        $voucher = $check->voucher;
        $query = app(QueryService::class)->issue([
            'directorate_id' => $voucher->directorate_id, 'addressed_to' => $voucher->creator->is_active ? $voucher->created_by : null,
            'subject' => $subject, 'details' => $details, 'document_id' => $voucher->id,
        ], $by);
        DB::transaction(function () use ($check, $query, $by, $voucher) {
            $check->forceFill(['status' => 'queried', 'audit_query_id' => $query->id, 'checked_by' => $by->id, 'checked_at' => now()])->save();
            $this->workflow->recordFinance($voucher, $by, MovementAction::Commented, 'Internal Audit: held and queried ('.$query->number.'): '.$query->subject);
        });
    }

    /** Vouchers waiting for Audit (oldest first). @return Collection<int, VoucherAuditCheck> */
    public function waiting(): Collection
    {
        return VoucherAuditCheck::whereIn('status', ['pending', 'queried'])->with('voucher.directorate', 'voucher.creator', 'voucher.budgetLine', 'auditQuery')
            ->orderBy('created_at')->get();
    }

    private function mustAudit(User $by, VoucherAuditCheck $check): void
    {
        if (! InternalAuditAccess::isAuditor($by)) {
            throw new AuthorizationException('Only Internal Audit checks vouchers.');
        }
        if ($check->voucher->created_by === $by->id) {
            throw new AuthorizationException('You raised this voucher, so another auditor checks it.');
        }
    }
}
