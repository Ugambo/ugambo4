<?php

namespace App\Services\TaxAudit;

use App\Enums\EnforcementAction;
use App\Enums\EnforcementStatus;
use App\Models\EnforcementCase;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\LegalAccess;
use App\Support\ReferenceNumber;
use App\Support\TaxAuditAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Compliance visits and what follows them: advice, reminders, demand notices,
 * sealing, distraint, payments seen, follow-up visits, and the outcome
 * (complied, referred to Legal, closed).
 */
class EnforcementService
{
    public function open(array $data, User $by, ?array $files = null): EnforcementCase
    {
        if (! TaxAuditAccess::isAuditor($by)) {
            throw new AuthorizationException('Only Tax Audit & Compliance records compliance visits.');
        }
        $visited = CarbonImmutable::parse($data['visited_on']);
        $this->notFuture($visited, 'visited_on');

        return DB::transaction(function () use ($data, $by, $files, $visited) {
            $case = new EnforcementCase(collect($data)->only((new EnforcementCase)->getFillable())->all());
            $case->number = ReferenceNumber::enforcement();
            $case->status = EnforcementStatus::Open;
            $case->officer_id = $data['officer_id'] ?? $by->id;
            $case->created_by = $by->id;
            $case->save();
            $case->steps()->create(['action' => EnforcementAction::Visit, 'done_on' => $visited, 'note' => $data['visit_note'] ?? $case->finding->label(), 'user_id' => $by->id]);
            Attachments::storeMany($files, $case, $by, 'enforcement');
            $this->log($by, $case, 'enforcement_opened', 'Recorded a compliance visit to '.$case->business_name.' ('.$case->number.')');
            if ($case->officer_id !== $by->id) {
                $this->tell($case, 'Enforcement case assigned to you: '.$case->business_name, $case->finding->label().'. Follow up by '.($case->follow_up_on?->format('j M Y') ?? '—').'.');
            }

            return $case;
        });
    }

    public function addStep(EnforcementCase $case, array $data, User $by, ?array $files = null): void
    {
        if (! TaxAuditAccess::canWorkOnEnforcement($by, $case) || ! $case->status->isOpen()) {
            throw new AuthorizationException('This case is not open, or is not yours.');
        }
        $action = EnforcementAction::from($data['action']);
        $on = CarbonImmutable::parse($data['done_on']);
        $this->notFuture($on, 'done_on');
        $amount = isset($data['amount']) && $data['amount'] !== '' ? round((float) $data['amount'], 2) : null;
        if (in_array($action, [EnforcementAction::DemandNotice, EnforcementAction::Payment], true) && ! $amount) {
            throw ValidationException::withMessages(['amount' => $action === EnforcementAction::Payment ? 'Enter the amount paid.' : 'Enter the amount demanded.']);
        }
        if ($action === EnforcementAction::Payment && $case->amount_demanded && $amount > $case->outstanding() + 0.004) {
            throw ValidationException::withMessages(['amount' => 'Only ₦'.number_format($case->outstanding(), 2).' is outstanding on the demand.']);
        }
        DB::transaction(function () use ($case, $action, $on, $amount, $data, $by, $files) {
            $case->steps()->create(['action' => $action, 'done_on' => $on, 'amount' => $amount, 'note' => $data['note'] ?? null, 'user_id' => $by->id]);
            if ($action === EnforcementAction::DemandNotice) {
                $case->amount_demanded = $amount;
            }
            if ($action === EnforcementAction::Payment) {
                $case->amount_paid = round((float) $case->amount_paid + $amount, 2);
            }
            $case->follow_up_on = $data['follow_up_on'] ?? null;
            $case->save();
            Attachments::storeMany($files, $case, $by, 'enforcement');
            $this->log($by, $case, 'enforcement_step', $action->label().' on '.$case->number.($amount ? ' (₦'.number_format($amount, 2).')' : ''));
        });
    }

    /** complied, legal or closed. */
    public function resolve(EnforcementCase $case, EnforcementStatus $status, string $note, User $by): void
    {
        if (! TaxAuditAccess::isAuditor($by) || ! $case->status->isOpen() || $status === EnforcementStatus::Open) {
            throw new AuthorizationException('Only Tax Audit & Compliance closes an enforcement case.');
        }
        if ($status === EnforcementStatus::Legal && $case->status === EnforcementStatus::Legal) {
            throw ValidationException::withMessages(['status' => 'The case is already with Legal Services.']);
        }
        $case->forceFill(['status' => $status, 'closed_on' => $status === EnforcementStatus::Legal ? null : today(), 'follow_up_on' => $status === EnforcementStatus::Legal ? $case->follow_up_on : null,
            'note' => trim(($case->note ? $case->note."\n" : '').today()->format('j M Y').': '.$status->label().'. '.$note)])->save();
        $this->log($by, $case, 'enforcement_'.$status->value, $status->label().': '.$case->number, ['note' => $note]);
        if ($status === EnforcementStatus::Legal && ($legal = LegalAccess::managers()->reject(fn ($u) => $u->is($by)))->isNotEmpty()) {
            Notification::send($legal, new OfficeNotice('Enforcement case referred to Legal: '.$case->business_name, Str::limit($note, 150), 'legal.referrals', [], $case->number));
        }
    }

    private function tell(EnforcementCase $case, string $headline, string $detail): void
    {
        $case->loadMissing('officer');
        if ($case->officer?->is_active) {
            Notification::send($case->officer, new OfficeNotice($headline, $detail, 'tax-audit.enforcement.show', [$case->id], $case->number));
        }
    }

    private function notFuture(CarbonImmutable $on, string $field): void
    {
        if ($on->gt(today()->endOfDay())) {
            throw ValidationException::withMessages([$field => 'The date cannot be in the future.']);
        }
    }

    private function log(User $by, EnforcementCase $case, string $event, string $text, array $props = []): void
    {
        activity('tax_audit')->causedBy($by)->performedOn($case)->event($event)
            ->withProperties($props + ['number' => $case->number, 'ip' => request()?->ip()])->log($text);
    }
}
