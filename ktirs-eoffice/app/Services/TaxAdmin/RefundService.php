<?php

namespace App\Services\TaxAdmin;

use App\Enums\RefundStatus;
use App\Models\Refund;
use App\Models\Setting;
use App\Models\Taxpayer;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Office;
use App\Support\ReferenceNumber;
use App\Support\Roles;
use App\Support\TaxAdminAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Refund claims: received at an office, reviewed by the officer (who recommends an amount),
 * approved by the tax administration manager — or by the Executive Chairman above the
 * threshold in settings — and paid by Finance & Accounts, who record the payment here.
 */
class RefundService
{
    public function receive(array $data, User $by): Refund
    {
        $taxpayer = Taxpayer::findOrFail($data['taxpayer_id']);
        $this->mustWork($by, (int) $data['revenue_centre_id']);
        if (! TaxAdminAccess::canSeeOffice($by, $taxpayer->revenue_centre_id)) {
            throw new AuthorizationException('This taxpayer is kept by another office.');
        }
        if (CarbonImmutable::parse($data['received_on'])->isAfter(today())) {
            throw ValidationException::withMessages(['received_on' => 'The date cannot be in the future.']);
        }
        $refund = Refund::create([
            'number' => ReferenceNumber::taxAdmin('RFD'), 'taxpayer_id' => $taxpayer->id, 'tax_head_id' => $data['tax_head_id'], 'revenue_centre_id' => (int) $data['revenue_centre_id'],
            'received_on' => $data['received_on'], 'amount_claimed' => round((float) $data['amount_claimed'], 2), 'grounds' => $data['grounds'],
            'status' => RefundStatus::Received, 'created_by' => $by->id,
        ]);
        activity('tax_admin')->causedBy($by)->performedOn($refund)->event('refund_received')
            ->log('Received refund claim '.$refund->number.' from '.$taxpayer->name.': ₦'.number_format((float) $refund->amount_claimed, 2));

        return $refund;
    }

    public function recommend(Refund $refund, float $amount, string $note, User $by): void
    {
        $this->mustWork($by, $refund->revenue_centre_id);
        if ($refund->status !== RefundStatus::Received) {
            throw ValidationException::withMessages(['amount_approved' => 'This claim is already '.mb_strtolower($refund->status->label()).'.']);
        }
        $amount = round($amount, 2);
        if ($amount <= 0 || $amount > (float) $refund->amount_claimed) {
            throw ValidationException::withMessages(['amount_approved' => 'Recommend an amount above zero and not more than the ₦'.number_format((float) $refund->amount_claimed, 2).' claimed.']);
        }
        $refund->forceFill(['status' => RefundStatus::Recommended, 'amount_approved' => $amount, 'review_note' => $note, 'recommended_by' => $by->id, 'recommended_at' => now()])->save();
        activity('tax_admin')->causedBy($by)->performedOn($refund)->event('refund_recommended')->log('Recommended a refund of ₦'.number_format($amount, 2).' on '.$refund->number);
        $approvers = $refund->needsEc() ? collect([Office::ec()])->filter() : TaxAdminAccess::managers();
        Notification::send($approvers->reject(fn ($u) => $u->is($by)), new OfficeNotice(
            'Refund to approve: '.$refund->taxpayer->name, '₦'.number_format($amount, 2).' recommended on '.$refund->number.'.', 'tax-admin.refunds.show', [$refund->id], 'Tax Administration',
        ));
    }

    public static function canApprove(Refund $refund, User $user): bool
    {
        return $refund->needsEc() ? $user->isEc() : TaxAdminAccess::isManager($user);
    }

    public function approve(Refund $refund, ?string $note, User $by): void
    {
        if ($refund->status !== RefundStatus::Recommended) {
            throw ValidationException::withMessages(['decision_note' => 'Only a recommended claim is approved.']);
        }
        if (! self::canApprove($refund, $by)) {
            throw new AuthorizationException($refund->needsEc() ? 'A refund above ₦'.number_format((float) Setting::get('refund_ec_threshold', 1000000)).' is approved by the Executive Chairman.' : 'A tax administration manager approves refunds.');
        }
        $refund->forceFill(['status' => RefundStatus::Approved, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
        activity('tax_admin')->causedBy($by)->performedOn($refund)->event('refund_approved')->log('Approved the refund of ₦'.number_format((float) $refund->amount_approved, 2).' on '.$refund->number);
        Notification::send(User::active()->permission(Roles::MANAGE_FINANCE)->get()->reject(fn ($u) => $u->is($by)), new OfficeNotice(
            'Refund to pay: '.$refund->taxpayer->name, '₦'.number_format((float) $refund->amount_approved, 2).' approved on '.$refund->number.'.', 'tax-admin.refunds.show', [$refund->id], 'Tax Administration',
        ));
    }

    public function reject(Refund $refund, string $note, User $by): void
    {
        if (! in_array($refund->status, [RefundStatus::Received, RefundStatus::Recommended], true)) {
            throw ValidationException::withMessages(['decision_note' => 'This claim is already '.mb_strtolower($refund->status->label()).'.']);
        }
        if (! TaxAdminAccess::isManager($by)) {
            throw new AuthorizationException('A tax administration manager (or the Executive Chairman) rejects a refund claim.');
        }
        $refund->forceFill(['status' => RefundStatus::Rejected, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
        activity('tax_admin')->causedBy($by)->performedOn($refund)->event('refund_rejected')->log('Rejected refund claim '.$refund->number.': '.$note);
        if (! $refund->creator->is($by)) {
            $refund->creator->notify(new OfficeNotice('Refund rejected: '.$refund->number, 'Inform '.$refund->taxpayer->name.': '.$note, 'tax-admin.refunds.show', [$refund->id], 'Tax Administration'));
        }
    }

    public function markPaid(Refund $refund, array $data, User $by): void
    {
        if (! $by->canManageFinance()) {
            throw new AuthorizationException('Finance & Accounts records the payment of a refund.');
        }
        if ($refund->status !== RefundStatus::Approved) {
            throw ValidationException::withMessages(['paid_on' => 'Only an approved refund is paid.']);
        }
        $on = CarbonImmutable::parse($data['paid_on']);
        if ($on->isAfter(today()) || $on->lt($refund->decided_at->startOfDay())) {
            throw ValidationException::withMessages(['paid_on' => 'The date must be between the approval and today.']);
        }
        $refund->forceFill(['status' => RefundStatus::Paid, 'paid_on' => $on, 'payment_reference' => $data['payment_reference'], 'paid_recorded_by' => $by->id])->save();
        activity('tax_admin')->causedBy($by)->performedOn($refund)->event('refund_paid')->log('Recorded the refund '.$refund->number.' paid ('.$data['payment_reference'].')');
        if (! $refund->creator->is($by)) {
            $refund->creator->notify(new OfficeNotice('Refund paid: '.$refund->number, 'Finance paid ₦'.number_format((float) $refund->amount_approved, 2).' to '.$refund->taxpayer->name.'.', 'tax-admin.refunds.show', [$refund->id], 'Tax Administration'));
        }
    }

    private function mustWork(User $by, ?int $office): void
    {
        if (! TaxAdminAccess::canWorkAt($by, $office)) {
            throw new AuthorizationException('You do not work on tax administration at this office.');
        }
    }
}
