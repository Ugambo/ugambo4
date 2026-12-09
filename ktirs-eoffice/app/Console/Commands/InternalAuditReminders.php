<?php

namespace App\Console\Commands;

use App\Enums\FindingStatus;
use App\Models\AuditEngagement;
use App\Models\AuditQuery;
use App\Models\InternalAuditFinding;
use App\Models\User;
use App\Models\VoucherAuditCheck;
use App\Notifications\OfficeNotice;
use App\Support\InternalAuditAccess;
use App\Support\WorkingDays;
use Illuminate\Console\Command;

/**
 * Working days: tells the officer queried (and the head) of query replies due on the next working
 * day and of replies overdue; tells the head of the department of findings whose response is
 * overdue, and the owner and head of agreed actions past their date; tells Internal Audit's
 * managers of what is overdue across the Service, of actions reported done waiting to be
 * verified and of vouchers waiting for the check; and, on Mondays, tells each lead (and the
 * managers) of audits running late. One notice per person.
 */
class InternalAuditReminders extends Command
{
    protected $signature = 'internal-audit:reminders';

    protected $description = 'Remind departments of audit queries and findings due, and Internal Audit of what waits for it';

    public function handle(): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $lines = [];
        $managers = InternalAuditAccess::managers()->pluck('id')->all();
        $nextDay = WorkingDays::add(today(), 1)->toDateString();

        foreach (AuditQuery::where('status', 'issued')->where('due_on', '<=', $nextDay)->with('directorate')->get() as $q) {
            $key = $q->isOverdue() ? 'queriesLate' : 'queriesDue';
            foreach (array_filter([$q->addressed_to, $q->directorate?->head_user_id]) as $id) {
                $lines[$id][$key][] = $q->number;
            }
            if ($q->isOverdue()) {
                foreach (array_unique(array_merge([$q->raised_by], $managers)) as $id) {
                    $lines[$id]['auditLate'][$q->number] = $q->number;
                }
            }
        }

        foreach (InternalAuditFinding::overdue()->with('directorate')->get() as $f) {
            $to = $f->status === FindingStatus::Open ? [$f->directorate?->head_user_id] : [$f->owner_id, $f->directorate?->head_user_id];
            foreach (array_unique(array_filter($to)) as $id) {
                $lines[$id][$f->status === FindingStatus::Open ? 'respond' : 'act'][] = $f->number;
            }
            foreach ($managers as $id) {
                $lines[$id]['auditLate'][$f->number] = $f->number;
            }
        }

        $toVerify = InternalAuditFinding::where('status', FindingStatus::Implemented->value)->get(['id', 'created_by']);
        foreach ($toVerify as $f) {
            foreach (array_unique(array_merge([$f->created_by], $managers)) as $id) {
                $lines[$id]['verify'] = ($lines[$id]['verify'] ?? 0) + 1;
            }
        }

        $vouchers = VoucherAuditCheck::where('status', 'pending')->count();
        if ($vouchers) {
            foreach (InternalAuditAccess::team()->pluck('id') as $id) {
                $lines[$id]['vouchers'] = $vouchers;
            }
        }

        if (today()->isMonday()) {
            foreach (AuditEngagement::open()->get()->filter->isLate() as $e) {
                foreach (array_unique(array_filter(array_merge([$e->lead_id], $managers))) as $id) {
                    $lines[$id]['late'][] = $e->number;
                }
            }
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['queriesLate']) ? 'Audit query reply overdue: '.implode(', ', array_unique($l['queriesLate'])) : null,
                isset($l['queriesDue']) ? 'Audit query reply due by tomorrow: '.implode(', ', array_unique($l['queriesDue'])) : null,
                isset($l['respond']) ? 'Response to audit finding overdue: '.implode(', ', array_unique($l['respond'])) : null,
                isset($l['act']) ? 'Agreed audit action past its date: '.implode(', ', array_unique($l['act'])) : null,
                isset($l['auditLate']) ? count($l['auditLate']).' audit query or finding(s) overdue in the departments' : null,
                isset($l['verify']) ? $l['verify'].' action(s) reported done, waiting to be verified' : null,
                isset($l['vouchers']) ? $l['vouchers'].' payment voucher(s) waiting for the check before payment' : null,
                isset($l['late']) ? 'Audits running late: '.implode(', ', array_unique($l['late'])) : null,
            ]);
            [$route, $params] = match (true) {
                isset($l['queriesLate']) || isset($l['queriesDue']) => ['internal-audit.queries.index', ['status' => 'to_me']],
                isset($l['respond']) || isset($l['act']) => ['internal-audit.findings.index', ['status' => 'mine']],
                isset($l['vouchers']) => ['internal-audit.vouchers.index', []],
                isset($l['verify']) => ['internal-audit.findings.index', ['status' => 'to_verify']],
                isset($l['auditLate']) => ['internal-audit.queries.index', ['status' => 'overdue']],
                default => ['internal-audit.engagements.index', ['status' => 'late']],
            };
            $user->notify(new OfficeNotice('Internal audit: action due', implode('. ', $parts).'.', $route, $params, 'Internal Audit'));
            $sent++;
        }
        $this->info("Sent {$sent} internal audit reminder(s).");

        return self::SUCCESS;
    }
}
