<?php

namespace Database\Seeders;

use App\Enums\AuditOutcome;
use App\Enums\EnforcementStatus;
use App\Models\AuditCase;
use App\Models\AuditPlan;
use App\Models\EmployerReturn;
use App\Models\RevenueCentre;
use App\Models\TaxHead;
use App\Models\User;
use App\Services\TaxAudit\AuditService;
use App\Services\TaxAudit\EnforcementService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample Tax Audit & Compliance work for the DEMO users: this year's audit plan with
 * cases at every stage (settled, response overdue, objected, paying by instalments,
 * records overdue, with Legal, closed nil…), next year's plan in draft, compliance
 * visits and enforcement, and last year's employers' annual returns.
 * Director TACD: DEMO-0038; tax auditor: DEMO-0039; Director Legal Services: DEMO-0042.
 * All taxpayers, TINs, amounts and references are fictitious.
 */
class DemoTaxAuditSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(AuditService $audits, EnforcementService $enforcement): void
    {
        if (AuditCase::exists() || AuditPlan::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $director = User::where('staff_id', 'DEMO-0038')->first();
        $auditor = User::where('staff_id', 'DEMO-0039')->first();
        if (! $director || ! $auditor) {
            return;
        }
        $heads = TaxHead::pluck('id', 'code');
        $office = fn (string $code) => RevenueCentre::where('code', $code)->value('id') ?? RevenueCentre::value('id');
        $day = fn (int $ago) => $this->now->subDays($ago)->startOfDay();
        $year = $this->now->year;

        // ---- This year's plan: prepared by the auditor, approved by the Director ----
        $plan = $this->at(330, fn () => $audits->createPlan(['year' => $year, 'title' => $year.' audit plan', 'notes' => 'Employers whose PAYE fell against staff numbers, and businesses whose assessments fell year on year.'], $auditor));
        $cases = [];
        $this->at(330, function () use ($audits, $plan, $auditor, $heads, $office, $year, &$cases) {
            foreach ([
                'gamji' => ['Gamji Bottling Company Ltd', '10234567-0001', 'employer', 'ARO-FUN', 'field', ['PAYE', 'WHT'], 'PAYE remitted fell 18% while the payroll grew.', 'Industrial Layout, Funtua'],
                'kankia' => ['Kankia Agro Mills Ltd', '10234567-0002', 'business', 'PITD', 'desk', ['DA'], 'Declared income fell two years running against rising turnover.', 'Kankia Road, Katsina'],
                'dutsinma' => ['Dutsinma Builders Nigeria Ltd', '10234567-0003', 'employer', 'PITD', 'field', ['PAYE'], 'Large site workforce; PAYE returned for office staff only.', 'Dutsinma Road, Katsina'],
                'malumfashi' => ['Malumfashi Hotels Ltd', '10234567-0004', 'employer', 'ARO-FUN', 'field', ['PAYE', 'DL'], 'Development levy not shown in the annual return.', 'Malumfashi'],
                'maiadua' => ['Mai\'adua Pharmacy Ltd', '10234567-0006', 'business', 'PITD', 'desk', ['DA'], 'Turnover declared lower than the trade association\'s survey.', 'IBB Way, Katsina'],
                'water' => ['Katsina State Water Board', null, 'mda', 'PITD', 'field', ['PAYE', 'WHT'], 'Withholding tax on contracts not remitted in full.', 'Water Board HQ, Katsina'],
                'funtua' => ['Funtua Textiles Ltd', '10234567-0008', 'employer', 'ARO-FUN', 'field', ['PAYE'], 'No annual return for two years.', 'Zaria Road, Funtua'],
                'daura' => ['Daura Bakeries Ltd', '10234567-0009', 'business', 'PITD', 'desk', ['DA'], 'Selected at random.', 'Daura'],
            ] as $key => [$name, $tin, $type, $centre, $kind, $taxes, $reason, $address]) {
                $cases[$key] = $audits->openCase([
                    'taxpayer_name' => $name, 'tin' => $tin, 'taxpayer_type' => $type, 'address' => $address, 'revenue_centre_id' => $office($centre),
                    'selection_reason' => $reason, 'audit_type' => $kind, 'tax_head_ids' => collect($taxes)->map(fn ($c) => $heads[$c] ?? null)->filter()->values()->all(),
                    'period_from' => ($year - 3).'-01-01', 'period_to' => ($year - 1).'-12-31',
                ], $auditor, $plan);
            }
        });
        $this->at(325, fn () => $audits->submitPlan($plan, $auditor));
        $this->at(320, fn () => $audits->decidePlan($plan->fresh(), $director, true, 'Approved. Start with the employers.'));
        $this->at(318, function () use ($audits, $cases, $director, $auditor) {
            foreach ($cases as $key => $case) {
                $lead = $key === 'funtua' ? $director : $auditor;
                $audits->assignTeam($case, $lead->id, $key === 'funtua' ? [$auditor->id] : [$director->id], $director);
            }
        });

        $records = [['description' => 'Payroll and PAYE schedules', 'due_on' => null], ['description' => 'Audited accounts and ledgers', 'due_on' => null]];
        $notice = function (AuditCase $case, int $ago, array $docs = []) use ($audits, $day, $records) {
            $this->at($ago, fn () => $audits->issueNotice($case->fresh(), $day($ago), array_map(fn ($d) => $d + ['due_on' => $day($ago - 14)->toDateString()], array_map(fn ($d) => array_filter($d), $docs ?: $records)), null, $this->lead($case)));
        };
        $start = fn (AuditCase $case, int $ago) => $this->at($ago, fn () => $case->documentsRequested()->whereNull('received_on')->get()->each(fn ($d) => $audits->receiveDocument($d, $day($ago), $this->lead($case))) && $audits->startAudit($case->fresh(), $day($ago), $case->audit_type->value === 'field' ? 'First visit to the taxpayer\'s office.' : 'Desk review of the returns and records.', $this->lead($case)));
        $finding = fn (AuditCase $case, ?string $tax, string $what, float $due, float $paid, float $penalty, float $interest) => $audits->saveFinding($case->fresh(), [
            'tax_head_id' => $tax ? ($heads[$tax] ?? null) : null, 'description' => $what, 'tax_due' => $due, 'tax_paid' => $paid, 'penalty' => $penalty, 'interest' => $interest,
        ], $this->lead($case));
        $issue = fn (AuditCase $case, int $ago) => $this->at($ago, fn () => $audits->issueFindings($case->fresh(), $day($ago), null, $this->lead($case)));
        $pay = fn (AuditCase $case, int $ago, float $amount, string $ref) => $this->at($ago, fn () => $audits->recordCollection($case->fresh(), ['received_on' => $day($ago)->toDateString(), 'amount' => $amount, 'reference' => $ref], $this->lead($case)));

        // Settled in full and closed
        $c = $cases['gamji'];
        $notice($c, 300);
        $start($c, 280);
        $this->at(230, function () use ($finding, $c) {
            $finding($c, 'PAYE', $this->now->year - 2 .': housing and transport allowances not taxed', 18_400_000, 15_250_000, 315_000, 220_500);
            $finding($c, 'WHT', 'Withholding tax not deducted on transport contracts', 2_100_000, 1_600_000, 50_000, 35_000);
        });
        $this->at(229, fn () => $audits->addEvent($c->fresh(), 'meeting', $day(229), 'Exit meeting with the Finance Manager; the findings were explained.', $auditor));
        $issue($c, 200);
        $this->at(190, fn () => $audits->recordResponse($c->fresh(), 'accepted', $day(190), null, $auditor));
        $pay($c, 170, 2_000_000, 'RRR-280115-001');
        $pay($c, 150, 2_270_500, 'RRR-280115-002');
        $this->at(145, fn () => $audits->close($c->fresh(), AuditOutcome::Settled, null, $director));

        // Findings issued; the taxpayer has not answered and the response is overdue
        $c = $cases['kankia'];
        $notice($c, 120);
        $start($c, 100);
        $this->at(40, fn () => $finding($c, 'DA', 'Turnover from sales to the state government not declared', 6_800_000, 4_900_000, 190_000, 133_000));
        $issue($c, 30);

        // Objected: the findings will be revised
        $c = $cases['dutsinma'];
        $notice($c, 150);
        $start($c, 130);
        $this->at(70, fn () => $finding($c, 'PAYE', 'Site workers paid in cash left out of PAYE', 5_400_000, 2_100_000, 330_000, 0));
        $issue($c, 60);
        $this->at(45, fn () => $audits->recordResponse($c->fresh(), 'objected', $day(45), 'Most site workers are casual labourers engaged through a contractor, not employees.', $auditor));

        // Accepted, paying in six instalments
        $c = $cases['malumfashi'];
        $notice($c, 200);
        $start($c, 180);
        $this->at(120, function () use ($finding, $c) {
            $finding($c, 'PAYE', 'Service charge shared to staff not taxed', 9_600_000, 7_800_000, 180_000, 126_000);
            $finding($c, 'DL', 'Development levy not deducted for 30 staff', 150_000, 60_000, 9_000, 0);
        });
        $issue($c, 110);
        $this->at(95, fn () => $audits->recordResponse($c->fresh(), 'accepted', $day(95), 'Asked to pay by instalments.', $auditor));
        $this->at(90, fn () => $audits->agreeInstalments($c->fresh(), 6, $day(60), 'Monthly, by the 10th.', $director));
        $pay($c, 60, 367_500, 'RRR-280611-001');
        $pay($c, 30, 367_500, 'RRR-280611-002');

        // Audit under way, findings drafted
        $c = $cases['maiadua'];
        $notice($c, 70);
        $start($c, 50);
        $this->at(20, fn () => $finding($c, 'DA', 'Sales to hospitals not in the books', 1_250_000, 800_000, 45_000, 0));

        // With Legal Services: findings issued, no answer, no payment
        $c = $cases['funtua'];
        $notice($c, 260);
        $start($c, 240);
        $this->at(180, fn () => $finding($c, 'PAYE', 'PAYE deducted from staff but not remitted', 22_000_000, 14_500_000, 750_000, 525_000));
        $issue($c, 170);
        $this->at(130, fn () => $audits->referToLegal($c->fresh(), 'No response to the findings or to two reminders. Please recover the assessment, by suit if necessary.', $director));

        // Audited, nothing more due
        $c = $cases['daura'];
        $notice($c, 220);
        $start($c, 200);
        $this->at(160, fn () => $audits->close($c->fresh(), AuditOutcome::Nil, 'Records reconciled with the returns; no additional tax due.', $director));

        // The Water Board stays planned (team assigned, no notice yet)

        // Opened outside the plan by the Director, records overdue
        $rimi = $this->at(45, fn () => $audits->openCase([
            'taxpayer_name' => 'Rimi Transport Services Ltd', 'tin' => '10234567-0010', 'taxpayer_type' => 'business', 'address' => 'Kano Road, Katsina',
            'revenue_centre_id' => $office('PITD'), 'selection_reason' => 'Withholding tax on its contracts with MDAs is far above the income it declares.',
            'audit_type' => 'desk', 'tax_head_ids' => array_values(array_filter([$heads['DA'] ?? null])), 'period_from' => ($year - 2).'-01-01', 'period_to' => ($year - 1).'-12-31',
            'lead_id' => $auditor->id,
        ], $director));
        $notice($rimi, 40, [['description' => 'Contracts and invoices with government agencies'], ['description' => 'Bank statements'], ['description' => 'Audited accounts']]);
        $this->at(30, fn () => $audits->receiveDocument($rimi->documentsRequested()->first(), $day(30), $auditor));

        // Next year's plan, being prepared
        $next = $this->at(10, fn () => $audits->createPlan(['year' => $year + 1, 'title' => ($year + 1).' audit plan', 'notes' => 'Draft: hotels and private schools.'], $auditor));
        $this->at(10, fn () => $audits->openCase([
            'taxpayer_name' => 'Katsina Motors Ltd', 'tin' => '10234567-0011', 'taxpayer_type' => 'employer', 'address' => 'Kofar Marusa, Katsina', 'revenue_centre_id' => $office('PITD'),
            'selection_reason' => 'Staff numbers doubled; PAYE unchanged.', 'audit_type' => 'field', 'tax_head_ids' => array_values(array_filter([$heads['PAYE'] ?? null])),
            'period_from' => ($year - 2).'-01-01', 'period_to' => $year.'-12-31',
        ], $auditor, $next));

        // ---- Compliance visits and enforcement ----
        $visit = fn (int $ago, array $data) => $this->at($ago, fn () => $enforcement->open($data + ['visited_on' => $day($ago)->toDateString(), 'officer_id' => $auditor->id], $auditor));
        $step = fn ($case, int $ago, string $action, ?float $amount, ?string $note, ?int $followIn = null) => $this->at($ago, fn () => $enforcement->addStep($case->fresh(), [
            'action' => $action, 'done_on' => $day($ago)->toDateString(), 'amount' => $amount, 'note' => $note, 'follow_up_on' => $followIn !== null ? $day($ago - $followIn)->toDateString() : null,
        ], $auditor));

        $visit(20, ['business_name' => 'Sabon Gari Phone Village, Shop 14', 'address' => 'Sabon Gari Market, Katsina', 'revenue_centre_id' => $office('PITD'), 'finding' => 'unregistered',
            'visit_note' => 'Trading for three years without a TIN. Owner advised to register within 14 days.', 'follow_up_on' => $day(3)->toDateString()]);

        $e = $visit(60, ['business_name' => 'Kofar Kaura Filling Station', 'tin' => '20345678-0001', 'address' => 'Kofar Kaura, Katsina', 'revenue_centre_id' => $office('PITD'), 'finding' => 'not_remitting',
            'visit_note' => 'Deducts PAYE from 12 attendants but has not remitted since January.']);
        $step($e, 50, 'demand_notice', 1_200_000, 'PAYE deducted and not remitted, January to August.', 14);
        $step($e, 35, 'payment', 500_000, 'Receipt RRR-281004-017 seen.', 45);

        $e = $visit(90, ['business_name' => 'Ajiwa Rice Processors', 'tin' => '20345678-0002', 'address' => 'Ajiwa', 'revenue_centre_id' => $office('PITD'), 'finding' => 'not_filing',
            'visit_note' => 'No annual returns for two years.']);
        $step($e, 80, 'reminder', null, 'Written reminder delivered.', 14);
        $this->at(70, fn () => $enforcement->resolve($e->fresh(), EnforcementStatus::Complied, 'Both annual returns filed.', $auditor));

        $e = $visit(120, ['business_name' => 'Yandaka Block Industry', 'address' => 'Yandaka', 'revenue_centre_id' => $office('ARO-FUN'), 'finding' => 'underpaying',
            'visit_note' => 'Pays a flat sum far below what its output suggests.']);
        $step($e, 110, 'demand_notice', 750_000, 'Additional tax for last year.', 21);
        $step($e, 85, 'sealing', null, 'Premises sealed after the demand was ignored; unsealed on undertaking to pay.', 14);
        $this->at(75, fn () => $enforcement->resolve($e->fresh(), EnforcementStatus::Legal, 'Undertaking not honoured. Please recover the ₦750,000 demanded.', $director));

        // ---- Last year's employers' annual returns (due by 31 January) ----
        $returnsYear = $year - 1;
        $due = EmployerReturn::dueDate($returnsYear);
        $on = fn (int $daysAfterDue) => CarbonImmutable::parse($due->toDateString())->addDays($daysAfterDue)->min($this->now)->toDateString();
        foreach ([
            ['Gamji Bottling Company Ltd', '10234567-0001', 'ARO-FUN', $on(-10), 210, 412_000_000, 31_900_000],
            ['Malumfashi Hotels Ltd', '10234567-0004', 'ARO-FUN', $on(-3), 64, 96_500_000, 7_200_000],
            ['Dutsinma Builders Nigeria Ltd', '10234567-0003', 'PITD', $on(-20), 35, 88_000_000, 6_400_000],
            ['Al-Qalam Private Academy', '30456789-0001', 'PITD', $on(-6), 48, 61_000_000, 3_900_000],
            ['Danmarna Specialist Hospital', '30456789-0002', 'PITD', $on(-1), 120, 240_000_000, 19_800_000],
            ['Katsina Motors Ltd', '10234567-0011', 'PITD', $on(23), 40, 52_000_000, 2_100_000],
            ['Funtua Textiles Ltd', '10234567-0008', 'ARO-FUN', null, null, null, null],
            ['Kankara Quarry Works', '30456789-0003', 'ARO-FUN', null, null, null, null],
        ] as [$name, $tin, $centre, $received, $staff, $emoluments, $paye]) {
            EmployerReturn::create([
                'year' => $returnsYear, 'employer_name' => $name, 'tin' => $tin, 'revenue_centre_id' => $office($centre), 'received_on' => $received,
                'staff_count' => $staff, 'total_emoluments' => $emoluments, 'paye_deducted' => $paye, 'recorded_by' => $auditor->id,
            ]);
        }
        if ($this->now->gt($due)) {
            EmployerReturn::where('year', $returnsYear)->where('employer_name', 'Funtua Textiles Ltd')->update(['reminded_on' => $on(15), 'reminders' => 1]);
        }
    }

    /** Runs a step as if on that day, so the record reads in order. */
    private function at(int $daysAgo, callable $fn): mixed
    {
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime(10, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }

    private function lead(AuditCase $case): User
    {
        return User::findOrFail($case->fresh()->lead_id);
    }
}
