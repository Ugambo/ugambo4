<?php

namespace Database\Seeders;

use App\Enums\AssessmentKind;
use App\Enums\ObjectionStatus;
use App\Enums\TaxpayerType;
use App\Models\Assessment;
use App\Models\BankLine;
use App\Models\RevenueCentre;
use App\Models\TaxHead;
use App\Models\Taxpayer;
use App\Models\TccApplication;
use App\Models\User;
use App\Services\TaxAdmin\AssessmentService;
use App\Services\TaxAdmin\ReconciliationService;
use App\Services\TaxAdmin\RefundService;
use App\Services\TaxAdmin\TccService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample revenue administration for the DEMO users: taxpayers at headquarters and Funtua;
 * assessments issued over the last months (paid, part paid, overdue, one objected and revised,
 * one draft); receipts from the payment platform and two bank statements, mostly matched, with
 * a credit not matched, one not revenue and a receipt with no credit; TCC application files at each
 * stage (one with adjustments, one approved and waiting for the platform's number); refund claims
 * at each stage.
 * Director PITD (manager): DEMO-0013; tax officers: DEMO-0046 (headquarters), DEMO-0047 (Funtua);
 * Revenue Accountant: DEMO-0036; Accounts officer: DEMO-0037.
 * All taxpayers, TINs, amounts, banks and references are fictitious.
 */
class DemoTaxAdminSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    private int $receipt = 7000;

    public function run(AssessmentService $assessments, ReconciliationService $reconciliation, TccService $tccs, RefundService $refunds): void
    {
        if (Taxpayer::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $director = User::where('staff_id', 'DEMO-0013')->first();
        $hqOfficer = User::where('staff_id', 'DEMO-0046')->first();
        $funOfficer = User::where('staff_id', 'DEMO-0047')->first();
        $accountant = User::where('staff_id', 'DEMO-0036')->first();
        $accounts = User::where('staff_id', 'DEMO-0037')->first();
        $hq = RevenueCentre::where('code', 'PITD')->first();
        $funtua = RevenueCentre::where('code', 'ARO-FUN')->first();
        $heads = TaxHead::pluck('id', 'code');
        if (! $director || ! $hqOfficer || ! $funOfficer || ! $accountant || ! $hq || ! $funtua || ! isset($heads['DA'], $heads['PAYE'], $heads['WHT'])) {
            return;
        }
        $year = (int) $this->now->year;

        // ---- Taxpayers ----
        $tp = [];
        foreach ([
            ['KT-1000001', 'Sample Agro Processing Ltd', TaxpayerType::Business, $hq, 'RC-100001', 'Industrial Layout, Katsina'],
            ['KT-1000002', 'Example Construction Co. Ltd', TaxpayerType::Business, $hq, 'RC-100002', 'IBB Way, Katsina'],
            ['KT-1000003', 'Demo Schools Ltd', TaxpayerType::Employer, $hq, 'RC-100003', 'Kofar Kaura, Katsina'],
            ['KT-1000004', 'Musa Danladi (trader)', TaxpayerType::Individual, $hq, null, 'Central Market, Katsina'],
            ['KT-1000005', 'Funtua Grains Ventures', TaxpayerType::Business, $funtua, 'BN-200005', 'Zaria Road, Funtua'],
            ['KT-1000006', 'Hassan Yahaya (contractor)', TaxpayerType::Individual, $funtua, null, 'GRA, Funtua'],
            [null, 'Bakori Poultry Farm', TaxpayerType::Business, $funtua, null, 'Bakori'],
            ['KT-1000008', 'Sample Hotels Ltd', TaxpayerType::Business, $hq, 'RC-100008', 'Daura Road, Katsina'],
        ] as $i => [$tin, $name, $type, $office, $rc, $address]) {
            $by = $office->is($funtua) ? $funOfficer : $hqOfficer;
            $tp[$i] = $this->at(160 - $i, fn () => $assessments->saveTaxpayer(null, [
                'tin' => $tin, 'name' => $name, 'type' => $type->value, 'phone' => '08000001'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'email' => null,
                'address' => $address, 'rc_number' => $rc, 'revenue_centre_id' => $office->id,
            ], $by));
        }

        // ---- Assessments: [taxpayer, head, kind, year, income, amount, days ago issued (null = draft)] ----
        $asm = [];
        foreach ([
            [0, 'DA', AssessmentKind::SelfAssessment, $year - 1, 48000000, 3600000, 120],
            [1, 'DA', AssessmentKind::BestOfJudgement, $year - 1, 30000000, 2250000, 95],
            [3, 'DA', AssessmentKind::Government, $year - 1, 2400000, 156000, 80],
            [4, 'DA', AssessmentKind::SelfAssessment, $year - 1, 9000000, 600000, 70],
            [5, 'DA', AssessmentKind::BestOfJudgement, $year - 1, 12000000, 900000, 50],
            [7, 'DA', AssessmentKind::Additional, $year - 2, 15000000, 1200000, 40],
            [2, 'PAYE', AssessmentKind::Additional, $year - 1, null, 850000, 20],
            [6, 'DA', AssessmentKind::Government, $year - 1, 3000000, 210000, null],
        ] as $i => [$t, $head, $kind, $y, $income, $amount, $ago]) {
            $taxpayer = $tp[$t];
            $by = $taxpayer->revenue_centre_id === $funtua->id ? $funOfficer : $hqOfficer;
            $a = $this->at(($ago ?? 3) + 2, fn () => $assessments->create([
                'taxpayer_id' => $taxpayer->id, 'tax_head_id' => $heads[$head], 'kind' => $kind->value, 'year' => $y, 'income' => $income, 'amount' => $amount,
                'revenue_centre_id' => $taxpayer->revenue_centre_id, 'basis' => $income ? 'Tax on assessable income of ₦'.number_format($income).' at the rates of the Personal Income Tax Act.' : 'Tax on emoluments under-deducted, found on audit of the '.$y.' annual return.',
            ], $by));
            if ($ago !== null) {
                $this->at($ago, fn () => $assessments->issue($a, $director));
            }
            $asm[$i] = $a->fresh();
        }

        // An objection partly upheld (revised), one refused, one open
        $o1 = $this->at(85, fn () => $assessments->receiveObjection($asm[1], ['received_on' => $this->now->subDays(85)->toDateString(), 'grounds' => 'The best of judgement assessment overstates our turnover; audited accounts for the year are attached.', 'amount_disputed' => 1000000], $hqOfficer));
        $this->at(60, fn () => $assessments->decideObjection($o1, ObjectionStatus::PartlyUpheld, ['revised_amount' => 1500000, 'decision' => 'Audited accounts accepted in part; turnover adjusted for inter-company sales. Assessment revised to ₦1,500,000.'], $director));
        $revised = Assessment::where('supersedes_id', $asm[1]->id)->first();
        $o2 = $this->at(65, fn () => $assessments->receiveObjection($asm[3], ['received_on' => $this->now->subDays(65)->toDateString(), 'grounds' => 'Income from the sale of a family farm should not be taxed.'], $funOfficer));
        $this->at(45, fn () => $assessments->decideObjection($o2, ObjectionStatus::Refused, ['decision' => 'The sale was part of the business; the proceeds are trading income.'], $director));
        $this->at(10, fn () => $assessments->receiveObjection($asm[5], ['received_on' => $this->now->subDays(10)->toDateString(), 'grounds' => 'The additional assessment double-counts the rental income already declared.', 'amount_disputed' => 400000], $hqOfficer));

        // ---- Receipts from the platform: [taxpayer or null, payer, tin, head, office, mda, bank, amount, days ago, assessment] ----
        $rows = [];
        $add = function (?Taxpayer $t, string $payer, string $head, RevenueCentre $office, ?string $mda, string $bank, float $amount, int $ago, ?Assessment $a = null) use (&$rows) {
            $n = $this->receipt++;
            $rows[] = [
                'receipt_number' => 'RCP-'.$n, 'paid_on' => $this->now->subDays($ago)->toDateString(), 'payer_name' => $t?->name ?? $payer, 'tin' => $t?->tin ?? '',
                'tax_head' => $head, 'office_code' => $office->code, 'mda' => $mda ?? '', 'bank' => $bank, 'payment_reference' => 'TRF'.$n, 'amount' => (string) $amount,
                'assessment_number' => $a?->number ?? '',
            ];
        };
        $add($tp[0], '', 'DA', $hq, null, 'Sample Bank', 3600000, 100, $asm[0]);
        $add($tp[2], '', 'PAYE', $hq, null, 'Sample Bank', 1250000, 58);
        $add($tp[2], '', 'PAYE', $hq, null, 'Sample Bank', 1265000, 28);
        $add($tp[3], '', 'DA', $hq, null, 'Second Sample Bank', 156000, 40, $asm[2]);
        $add($tp[2], '', 'PAYE', $hq, null, 'Sample Bank', 850000, 15, $asm[6]);   // the additional PAYE, paid before the TCC
        $add($tp[4], '', 'DA', $funtua, null, 'Second Sample Bank', 300000, 55, $asm[3]);
        $add($tp[5], '', 'DA', $funtua, null, 'Second Sample Bank', 450000, 30, $asm[4]);
        $add($tp[1], '', 'DA', $hq, null, 'Sample Bank', 750000, 35, $revised);
        $add($tp[7], '', 'WHT', $hq, null, 'Sample Bank', 320000, 25);
        $add(null, 'Katsina State Ministry of Works', 'WHT', $hq, null, 'Sample Bank', 1480000, 21);
        $add(null, 'Sample Transport Union', 'NTR', $hq, 'Ministry of Commerce', 'Second Sample Bank', 250000, 18);
        $add(null, 'Example Market Association', 'NTR', $funtua, 'Funtua Local Government', 'Second Sample Bank', 95000, 16);
        $add(null, 'Sample Clinic Ltd', 'NTR', $hq, 'Ministry of Health', 'Sample Bank', 180000, 14);
        $add($tp[0], '', 'DL', $hq, null, 'Sample Bank', 100000, 12);
        $add($tp[7], '', 'DL', $hq, null, 'Sample Bank', 100000, 12);
        $add($tp[2], '', 'PAYE', $hq, null, 'Sample Bank', 1270000, 6);
        $add($tp[6], '', 'DA', $funtua, null, 'Second Sample Bank', 60000, 4);
        $add(null, 'Sample Filling Station', 'NTR', $funtua, 'Ministry of Commerce', 'Second Sample Bank', 45000, 2);
        $this->at(1, fn () => $reconciliation->importReceipts($rows, $accountant));

        // ---- Bank statements: credits for the receipts (some by reference, some without), one transfer, one unknown credit ----
        $statements = ['Sample Bank' => [], 'Second Sample Bank' => []];
        foreach ($rows as $i => $r) {
            if ($i === 16) {
                continue; // paid two days ago: not yet on a statement
            }
            $byRef = $i % 4 !== 1;
            $statements[$r['bank']][] = [
                'value_date' => CarbonImmutable::parse($r['paid_on'])->addDays($byRef ? 0 : 1)->toDateString(),
                'reference' => $byRef ? $r['payment_reference'] : 'NIP/'.(900000 + $i), 'narration' => strtoupper($r['payer_name']).' '.$r['tax_head'], 'amount' => $r['amount'],
            ];
        }
        $statements['Sample Bank'][] = ['value_date' => $this->now->subDays(20)->toDateString(), 'reference' => 'TRF-INT-0042', 'narration' => 'TRANSFER FROM KTIRS COLLECTION ACCOUNT', 'amount' => '5000000'];
        $statements['Sample Bank'][] = ['value_date' => $this->now->subDays(11)->toDateString(), 'reference' => 'NIP/777123', 'narration' => 'PAYMENT KTIRS', 'amount' => '275000'];
        $statements['Second Sample Bank'][] = ['value_date' => $this->now->subDays(9)->toDateString(), 'reference' => 'CHG/0099', 'narration' => 'ACCOUNT MAINTENANCE CHARGE', 'amount' => '-2500'];
        $this->at(1, function () use ($reconciliation, $statements, $accountant) {
            $reconciliation->importStatement('Sample Bank', '1000000001', $statements['Sample Bank'], 'sample-bank.csv', $accountant);
            $reconciliation->importStatement('Second Sample Bank', '2000000002', $statements['Second Sample Bank'], 'second-sample-bank.csv', $accountant);
            $reconciliation->autoMatch($accountant);
        });
        $transfer = BankLine::where('reference', 'TRF-INT-0042')->first();
        if ($transfer) {
            $this->at(1, fn () => $reconciliation->exclude($transfer, 'Internal transfer between KTIRS accounts', $accountant));
        }

        // ---- TCC applications (files: the certificates themselves are issued on the TCC platform) ----
        $minute = 'Assessed for the three years against the returns and receipts; all tax due is paid. Recommended for approval.';
        $issuedTcc = $this->at(45, fn () => $tccs->receive(['taxpayer_id' => $tp[0]->id, 'revenue_centre_id' => $hq->id, 'received_on' => $this->now->subDays(45)->toDateString(), 'purpose' => 'State government contract'], $hqOfficer));
        $this->review($tccs, $issuedTcc, $hqOfficer, 42);
        $this->at(41, fn () => $tccs->recommend($issuedTcc->fresh(), $director->id, $minute, $hqOfficer));
        $this->at(40, fn () => $tccs->approve($issuedTcc->fresh(), 'Approved.', $director));
        $this->at(39, fn () => $tccs->recordIssued($issuedTcc->fresh(), ['tcc_number' => 'TCC/'.$this->now->year.'/004512', 'issued_on' => $this->now->subDays(39)->toDateString()], null, $hqOfficer));

        // Approved by the Director: back with the officer to issue on the platform and record the number
        $approvedTcc = $this->at(12, fn () => $tccs->receive(['taxpayer_id' => $tp[2]->id, 'revenue_centre_id' => $hq->id, 'received_on' => $this->now->subDays(12)->toDateString(), 'purpose' => 'Renewal of contractor registration'], $hqOfficer));
        $this->review($tccs, $approvedTcc, $hqOfficer, 10);
        $this->at(8, fn () => $tccs->recommend($approvedTcc->fresh(), $director->id, $minute, $hqOfficer));
        $this->at(1, fn () => $tccs->approve($approvedTcc->fresh(), null, $director));

        // With the Director: the income for the last year was adjusted from a bank statement, the extra tax paid
        $recommended = $this->at(9, fn () => $tccs->receive(['taxpayer_id' => $tp[3]->id, 'revenue_centre_id' => $hq->id, 'received_on' => $this->now->subDays(9)->toDateString(), 'purpose' => 'Bank loan', 'minute' => 'Application letter and three years\' receipts brought by the taxpayer.'], $hqOfficer));
        $this->review($tccs, $recommended, $hqOfficer, 7);
        $this->at(7, fn () => $tccs->adjust($recommended->fresh(), ['year' => $year - 1, 'field' => 'income', 'amount' => 1200000, 'reason' => 'Rent received in '.($year - 1).' shown on the bank statement, not in the return.'], $hqOfficer));
        $this->at(7, fn () => $tccs->adjust($recommended->fresh(), ['year' => $year - 1, 'field' => 'tax_assessed', 'amount' => 96000, 'reason' => 'Tax on the rent added to the income.'], $hqOfficer));
        $this->at(6, fn () => $tccs->adjust($recommended->fresh(), ['year' => $year - 1, 'field' => 'tax_paid', 'amount' => 96000, 'reason' => 'Paid on the platform after the query (receipt seen).'], $hqOfficer));
        $this->at(5, fn () => $tccs->recommend($recommended->fresh(), $director->id, 'Income for '.($year - 1).' adjusted for rent (see adjustments); the extra tax is paid. Recommended.', $hqOfficer));

        // Overdue at Funtua: only part assessed, sent to the Area Revenue Controller for advice
        $overdue = $this->at(20, fn () => $tccs->receive(['taxpayer_id' => $tp[5]->id, 'revenue_centre_id' => $funtua->id, 'received_on' => $this->now->subDays(20)->toDateString(), 'purpose' => 'Local government contract'], $funOfficer));
        $this->at(17, fn () => $tccs->saveReview($overdue->fresh(), $overdue->years->map->only(['year', 'income', 'tax_assessed', 'tax_paid', 'receipts'])->all(), ['identity' => true, 'three_years' => true], $funOfficer));
        $this->at(16, fn () => $tccs->note($overdue->fresh(), 'Returns for the earliest year are not on the file; asked the taxpayer to bring them.', $funOfficer));

        // Refused by the Director on the officer's minute
        $refused = $this->at(30, fn () => $tccs->receive(['taxpayer_id' => $tp[1]->id, 'revenue_centre_id' => $hq->id, 'received_on' => $this->now->subDays(30)->toDateString(), 'purpose' => 'Travel'], $hqOfficer));
        $this->at(28, fn () => $tccs->send($refused->fresh(), $director->id, 'The revised assessment for '.($year - 1).' is not fully paid (₦750,000 outstanding). For refusal, please.', $hqOfficer));
        $this->at(26, fn () => $tccs->refuse($refused->fresh(), 'The revised assessment for '.($year - 1).' is not fully paid (₦750,000 outstanding).', $director));

        $this->at(2, fn () => $tccs->receive(['taxpayer_id' => $tp[4]->id, 'revenue_centre_id' => $funtua->id, 'received_on' => $this->now->subDays(2)->toDateString(), 'purpose' => 'Supply contract'], $funOfficer));

        // ---- Refunds ----
        $this->at(8, fn () => $refunds->receive(['taxpayer_id' => $tp[2]->id, 'tax_head_id' => $heads['PAYE'], 'revenue_centre_id' => $hq->id, 'received_on' => $this->now->subDays(8)->toDateString(), 'amount_claimed' => 120000, 'grounds' => 'PAYE for March paid twice (two receipts for the same month).'], $hqOfficer));
        $big = $this->at(25, fn () => $refunds->receive(['taxpayer_id' => $tp[0]->id, 'tax_head_id' => $heads['WHT'], 'revenue_centre_id' => $hq->id, 'received_on' => $this->now->subDays(25)->toDateString(), 'amount_claimed' => 2400000, 'grounds' => 'Withholding tax credit notes exceed the tax assessed for the year.'], $hqOfficer));
        $this->at(18, fn () => $refunds->recommend($big, 2100000, 'Credit notes checked against the receipts; ₦300,000 of the notes are for another year.', $hqOfficer));
        $approved = $this->at(40, fn () => $refunds->receive(['taxpayer_id' => $tp[5]->id, 'tax_head_id' => $heads['DA'], 'revenue_centre_id' => $funtua->id, 'received_on' => $this->now->subDays(40)->toDateString(), 'amount_claimed' => 90000, 'grounds' => 'Paid ₦90,000 more than assessed.'], $funOfficer));
        $this->at(35, fn () => $refunds->recommend($approved, 90000, 'Overpayment confirmed against the assessment and receipts.', $funOfficer));
        $this->at(30, fn () => $refunds->approve($approved->fresh(), null, $director));
        $paid = $this->at(70, fn () => $refunds->receive(['taxpayer_id' => $tp[3]->id, 'tax_head_id' => $heads['DA'], 'revenue_centre_id' => $hq->id, 'received_on' => $this->now->subDays(70)->toDateString(), 'amount_claimed' => 25000, 'grounds' => 'Paid into the wrong revenue code.'], $hqOfficer));
        $this->at(66, fn () => $refunds->recommend($paid, 25000, 'Payment confirmed on the bank statement.', $hqOfficer));
        $this->at(60, fn () => $refunds->approve($paid->fresh(), 'Approved.', $director));
        if ($accounts) {
            $this->at(55, fn () => $refunds->markPaid($paid->fresh(), ['paid_on' => $this->now->subDays(55)->toDateString(), 'payment_reference' => 'PV-DEMO-0155'], $accounts));
        }
    }

    private function review(TccService $tccs, TccApplication $app, User $by, int $ago): void
    {
        $app = $app->fresh('years');
        // Years before the e-Office have no records here: the officer types them from the returns file.
        $known = $app->years->firstWhere(fn ($y) => (float) $y->income > 0);
        $years = $app->years->map(function ($y) use ($known) {
            $row = $y->only(['year', 'income', 'tax_assessed', 'tax_paid', 'receipts']);
            if ($known && (float) $y->income <= 0) {
                $factor = 1 - 0.08 * ($known->year - $y->year);
                $tax = round((float) $known->tax_assessed * $factor, -3);
                $row = ['year' => $y->year, 'income' => round((float) $known->income * $factor, -3), 'tax_assessed' => $tax, 'tax_paid' => $tax, 'receipts' => 'Returns file (paid before the e-Office)'];
            }

            return $row;
        })->all();
        $this->at($ago, fn () => $tccs->saveReview($app, $years, array_fill_keys(array_keys(TccApplication::CHECKS), true), $by));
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
