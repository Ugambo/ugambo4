<?php

namespace Database\Seeders;

use App\Enums\AuditStatus;
use App\Enums\EngagementStatus;
use App\Models\AuditCase;
use App\Models\AuditEngagement;
use App\Models\AuditRisk;
use App\Models\Directorate;
use App\Models\User;
use App\Services\Audit\WorkingPaperService;
use App\Services\InternalAudit\RiskService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample risk register and working papers for the DEMO users: seven risks across the departments
 * (one due for review, one being treated with an update from the department, one closed), linked to
 * the audits in fieldwork and reported; three working papers on the audit in fieldwork (reviewed,
 * waiting for review, draft) and two on the tax audit case in progress (reviewed, returned).
 * Internal Audit: DEMO-0061 head, DEMO-0062 and DEMO-0063 auditors. Tax Audit: DEMO-0038 Director,
 * DEMO-0039 auditor. Facts and amounts are fictitious.
 */
class DemoRiskPapersSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(RiskService $risks, WorkingPaperService $papers): void
    {
        if (AuditRisk::exists()) {
            return;
        }
        $p = User::whereIn('staff_id', ['DEMO-0061', 'DEMO-0062', 'DEMO-0063', 'DEMO-0038', 'DEMO-0039'])->get()->keyBy('staff_id');
        if ($p->count() < 5) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();
        [$head, $fatima, $yahaya] = [$p['DEMO-0061'], $p['DEMO-0062'], $p['DEMO-0063']];
        $dir = fn (string $code) => Directorate::where('abbreviation', $code)->value('id');

        $register = [
            // days ago, code, title, description, category, L, I, controls, rating, mitigation, target (days from now)
            [200, 'FAD', 'Payments made without complete supporting documents', 'Vouchers paid without receipts or approvals could hide overpayment or fraud.', 'financial', 3, 5, 'Voucher checklist; Internal Audit check before payment.', 'partial', 'Apply the checklist to every voucher; return incomplete ones.', 45],
            [160, 'AGSD', 'Stores issued without approved requisitions', 'Items leave the store without a signed requisition, so losses cannot be traced.', 'operational', 3, 3, 'Store ledger and bin cards.', 'weak', 'Issue only on approved requisitions; monthly stock count.', 30],
            [120, 'ICTD', 'Loss of revenue data through a server failure', 'A failure of the main server without a tested backup would lose collection records.', 'ict', 2, 5, 'Nightly backup to a second disk.', 'partial', 'Keep a copy off-site and test a restore every quarter.', 60],
            [100, 'TACD', 'Audit findings settled without proper approval', 'An assessment reduced at the taxpayer\'s request without the Director\'s approval.', 'fraud', 2, 4, 'Director approves every change to findings.', 'effective', null, null],
            [90, 'HCMD', 'Officers kept on the payroll after leaving the Service', 'Salaries paid to officers who have retired, resigned or died.', 'financial', 3, 4, 'Monthly payroll check against the nominal roll.', 'partial', 'Reconcile the payroll with HR exits every month.', 20],
            [60, 'PITD', 'Unregistered taxpayers in the informal sector', 'Traders outside the tax net reduce what the Service can collect.', 'strategic', 4, 3, null, 'none', 'Enumeration drive in the area offices.', 120],
            [300, 'AGSD', 'Fuel coupons issued without logbooks', 'Fuel drawn for vehicles that did not move.', 'operational', 2, 2, 'Vehicle logbooks checked monthly.', 'effective', null, null],
        ];
        $made = [];
        foreach ($register as $i => [$ago, $code, $title, $desc, $cat, $l, $impact, $controls, $rating, $mitigation, $target]) {
            if (! $dir($code)) {
                continue;
            }
            $made[$code.$i] = $this->at($ago, fn () => $risks->save(null, [
                'title' => $title, 'description' => $desc, 'category' => $cat, 'directorate_id' => $dir($code), 'likelihood' => $l, 'impact' => $impact,
                'controls' => $controls, 'control_rating' => $rating, 'mitigation' => $mitigation,
                'target_on' => $target ? $this->now->addDays($target)->toDateString() : null,
            ], $i % 2 ? $yahaya : $fatima));
        }
        // The Finance risk was reviewed and has fallen; the payroll risk has an update from HR; the fuel risk is closed.
        if ($r = $made['FAD0'] ?? null) {
            $this->at(20, fn () => $risks->review($r->fresh(), ['likelihood' => 2, 'impact' => 5, 'residual_likelihood' => 1, 'residual_impact' => 4, 'control_rating' => 'effective',
                'note' => 'Checklist now applied to every voucher seen in the sample.'], $fatima));
        }
        if (($r = $made['HCMD4'] ?? null) && $r->owner) {
            $this->at(10, fn () => $risks->progress($r->fresh(), 'Payroll reconciled with HR exits for the last two months; three names removed.', $r->owner));
        }
        if ($r = $made['AGSD6'] ?? null) {
            $this->at(5, fn () => $risks->close($r->fresh(), 'Fuel now issued by card against the logbook; risk no longer applies.', $head));
        }

        // Audits linked to the risks they cover; a finding linked to its risk
        $fieldwork = AuditEngagement::where('status', EngagementStatus::Fieldwork->value)->orderBy('id')->first();
        $reported = AuditEngagement::where('status', EngagementStatus::Reported->value)->orderBy('id')->first();
        if ($reported && ($r = $made['FAD0'] ?? null)) {
            $reported->risks()->syncWithoutDetaching([$r->id]);
            $reported->findings()->orderBy('id')->first()?->update(['audit_risk_id' => $r->id]);
        }
        if ($fieldwork) {
            $local = AuditRisk::where('directorate_id', $fieldwork->directorate_id)->pluck('id');
            $fieldwork->risks()->syncWithoutDetaching($local->isNotEmpty() ? $local->all() : array_filter([($made['PITD5'] ?? null)?->id]));

            // Working papers on the audit in fieldwork
            $lead = $fieldwork->lead ?? $fatima;
            $other = $lead->is($fatima) ? $yahaya : $fatima;
            if (! $fieldwork->isOnTeam($other)) {
                $fieldwork->forceFill(['team_ids' => array_values(array_unique(array_merge((array) $fieldwork->team_ids, [$other->id])))])->save();
            }
            $wp1 = $this->at(12, fn () => $papers->create($fieldwork, ['title' => 'Cash count at the office', 'objective' => 'Confirm the cash held agrees with the cash book.',
                'work_done' => 'Counted the cash in the safe with the cashier present and compared it with the cash book balance.', 'results' => 'Cash agreed with the cash book; two days\' collections not yet banked.',
                'conclusion' => 'Cash is safe but banking is late. Raise with the head of office.'], null, $other));
            $this->at(11, fn () => $papers->submit($wp1, $other));
            $this->at(10, fn () => $papers->review($wp1->fresh(), true, 'Agreed. Use in the finding on late banking.', $head));
            $wp2 = $this->at(6, fn () => $papers->create($fieldwork, ['title' => 'Receipts against bank lodgements, sample of 40', 'objective' => 'Test that every receipt issued was banked.',
                'work_done' => 'Picked 40 receipts at random from the quarter and traced each to the bank statement.', 'results' => '38 traced; 2 receipts (₦84,000 in all) not found on the statement.',
                'conclusion' => 'Two receipts unexplained. Query the head of office.'], null, $other));
            $this->at(5, fn () => $papers->submit($wp2, $other));
            $this->at(2, fn () => $papers->create($fieldwork, ['title' => 'Review of the vehicle logbooks', 'work_done' => 'Logbooks for two vehicles obtained; review begun.'], null, $lead));
        }

        // Working papers on the tax audit case in progress
        $case = AuditCase::where('status', AuditStatus::InProgress->value)->orderBy('id')->first();
        if ($case) {
            $auditor = $case->lead ?? $p['DEMO-0039'];
            $reviewer = $auditor->is($p['DEMO-0038']) ? $p['DEMO-0039'] : $p['DEMO-0038'];
            $t1 = $this->at(8, fn () => $papers->create($case, ['title' => 'PAYE reconciliation, payroll against returns', 'objective' => 'Find pay not taxed under PAYE.',
                'work_done' => 'Compared the payroll for each month with the PAYE returns filed.', 'results' => 'Housing and transport allowances left out of taxable pay.',
                'conclusion' => 'Additional PAYE is due on allowances for the period.'], null, $auditor));
            $this->at(7, fn () => $papers->submit($t1, $auditor));
            $this->at(6, fn () => $papers->review($t1->fresh(), true, null, $reviewer));
            $t2 = $this->at(4, fn () => $papers->create($case, ['title' => 'Withholding tax on contracts', 'work_done' => 'Listed contract payments from the ledger.',
                'conclusion' => 'WHT not deducted on some payments.'], null, $auditor));
            $this->at(3, fn () => $papers->submit($t2, $auditor));
            $this->at(1, fn () => $papers->review($t2->fresh(), false, 'List each payment with the WHT due on it, and attach the ledger pages.', $reviewer));
        }
    }

    private function at(int $daysAgo, callable $fn): mixed
    {
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime(10, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
