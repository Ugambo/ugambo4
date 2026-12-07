<?php

namespace App\Console\Commands;

use App\Enums\AuditStatus;
use App\Enums\EnforcementStatus;
use App\Models\AuditCase;
use App\Models\EnforcementCase;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\TaxAudit\AuditService;
use Illuminate\Console\Command;

/**
 * Working days: tells each audit lead what is waiting on them (a taxpayer's response or
 * records past their date), and each enforcement officer which follow-ups are due.
 * One notice per person, so nobody gets a message per case.
 */
class TaxAuditReminders extends Command
{
    protected $signature = 'taxaudit:reminders';

    protected $description = 'Remind audit leads and enforcement officers of responses, records and follow-ups past their date';

    public function handle(AuditService $audits): int
    {
        $today = today()->toDateString();
        $lines = [];
        $managers = null;
        $owners = function (?int $userId) use (&$managers, $audits): array {
            if ($userId) {
                return [$userId];
            }
            $managers ??= $audits->managers()->pluck('id')->all();

            return $managers;
        };

        $responses = AuditCase::where('status', AuditStatus::FindingsIssued->value)->whereNotNull('response_due_on')->whereDate('response_due_on', '<', $today)->get(['id', 'lead_id']);
        foreach ($responses as $case) {
            foreach ($owners($case->lead_id) as $id) {
                $lines[$id]['responses'] = ($lines[$id]['responses'] ?? 0) + 1;
            }
        }

        $records = AuditCase::whereIn('status', [AuditStatus::Notified->value, AuditStatus::InProgress->value])->whereHas('documentsRequested', fn ($q) => $q->whereNull('received_on')->whereNotNull('due_on')->whereDate('due_on', '<', $today))
            ->get(['id', 'lead_id']);
        foreach ($records as $case) {
            foreach ($owners($case->lead_id) as $id) {
                $lines[$id]['records'] = ($lines[$id]['records'] ?? 0) + 1;
            }
        }

        $followUps = EnforcementCase::where('status', EnforcementStatus::Open->value)->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', $today)->get(['id', 'officer_id', 'created_by']);
        foreach ($followUps as $case) {
            $id = $case->officer_id ?? $case->created_by;
            $lines[$id]['follow_ups'] = ($lines[$id]['follow_ups'] ?? 0) + 1;
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['responses']) ? $l['responses'].' audit(s) where the taxpayer\'s response is overdue' : null,
                isset($l['records']) ? $l['records'].' audit(s) with records not produced by their date' : null,
                isset($l['follow_ups']) ? $l['follow_ups'].' enforcement follow-up(s) due' : null,
            ]);
            $onlyEnforcement = array_keys($l) === ['follow_ups'];
            $user->notify(new OfficeNotice(
                'Tax audit: action due',
                ucfirst(implode('; ', $parts)).'.',
                $onlyEnforcement ? 'tax-audit.enforcement.index' : 'tax-audit.cases.index',
                $onlyEnforcement ? ['due' => 1] : ['status' => 'open'],
                'Tax Audit',
            ));
            $sent++;
        }
        $this->info("Sent {$sent} tax audit reminder(s).");

        return self::SUCCESS;
    }
}
