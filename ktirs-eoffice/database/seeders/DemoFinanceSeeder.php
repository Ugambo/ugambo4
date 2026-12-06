<?php

namespace Database\Seeders;

use App\Enums\BudgetAdjustmentKind;
use App\Enums\DocumentType;
use App\Enums\Urgency;
use App\Models\BudgetLine;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentWorkflow;
use App\Services\Finance\BudgetService;
use App\Services\Finance\PaymentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * A sample budget for the DEMO users: lines for the year by economic code (agency-wide
 * and per department) with their appropriation, a supplementary budget and a virement;
 * payment vouchers approved against them, paid in full with deductions, paid in part,
 * paid and reversed, and waiting for payment. The Accounts officer is DEMO-0037.
 * All codes, amounts, payees and references are fictitious.
 */
class DemoFinanceSeeder extends Seeder
{
    public function run(DocumentWorkflow $flow, BudgetService $budget, PaymentService $payments): void
    {
        if (BudgetLine::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);

        $u = fn (string $staffId) => User::where('staff_id', $staffId)->first();
        $accounts = $u('DEMO-0037');
        $dirFod = $u('DEMO-0010');
        $staffFod = $u('DEMO-0011');
        $dirPit = $u('DEMO-0013');
        $staffPit = $u('DEMO-0014');
        $dirAgs = $u('DEMO-0016');
        $staffAgs = $u('DEMO-0017');
        $dirFad = $u('DEMO-0019');
        $staffFad = $u('DEMO-0020');
        if (! $accounts || ! $dirFod || ! $staffFod || ! $dirPit || ! $staffPit || ! $dirAgs || ! $staffAgs || ! $dirFad || ! $staffFad) {
            return;
        }
        $at = function (int $daysAgo, callable $fn) {
            Carbon::setTestNow(now()->subDays($daysAgo)->setTime(11, 0));
            try {
                return $fn();
            } finally {
                Carbon::setTestNow();
            }
        };
        $dir = fn (string $abbr) => Directorate::where('abbreviation', $abbr)->value('id');
        $year = now()->year;

        // code, name, category, department (null = agency-wide), appropriation (₦)
        $plan = [
            ['21010101', 'Salaries and wages', 'personnel', null, 1_250_000_000],
            ['21020101', 'Allowances', 'personnel', null, 310_000_000],
            ['22020901', 'Staff training and development', 'overhead', null, 45_000_000],
            ['22020301', 'Printing of non-security documents', 'overhead', 'FOD', 12_000_000],
            ['22020401', 'Fuel and lubricants (enforcement vehicles)', 'overhead', 'FOD', 6_500_000],
            ['22021007', 'Field enforcement and tax audit expenses', 'overhead', 'FOD', 8_000_000],
            ['22020301', 'Printing of non-security documents', 'overhead', 'PITD', 5_000_000],
            ['22020902', 'Taxpayer enlightenment', 'overhead', 'PITD', 4_000_000],
            ['22020201', 'Electricity charges', 'overhead', 'AGSD', 18_000_000],
            ['22020401', 'Fuel and lubricants (generators and pool vehicles)', 'overhead', 'AGSD', 15_000_000],
            ['23010112', 'Purchase of office furniture and fittings', 'capital', 'AGSD', 25_000_000],
            ['22021002', 'Bank charges', 'overhead', 'FAD', 2_000_000],
            ['23010113', 'Purchase of computers and accessories', 'capital', 'FAD', 30_000_000],
        ];
        $lines = [];
        foreach ($plan as $i => [$code, $name, $category, $abbr, $amount]) {
            $line = BudgetLine::create(['code' => $code, 'name' => $name, 'category' => $category, 'directorate_id' => $abbr ? $dir($abbr) : null, 'sort_order' => $i, 'is_active' => true]);
            $budget->setAllocation($line, $year, $amount, $accounts);
            $budget->setAllocation($line, $year - 1, round($amount * 0.9, -3), $accounts);
            $lines[$code.'/'.($abbr ?? 'ALL')] = $line;
        }

        // Changes during the year
        $at(60, fn () => $budget->adjust($lines['22020401/AGSD'], $year, BudgetAdjustmentKind::Supplementary, 5_000_000, 'KTIRS/EC/APP/'.$year.'/014', 'Diesel price increase (sample).', $accounts));
        $at(30, fn () => $budget->virement($lines['22020902/PITD'], $lines['22020301/PITD'], $year, 1_500_000, 'KTIRS/EC/APP/'.$year.'/027', 'Extra returns forms for the filing season (sample).', $accounts));

        // Vouchers approved by the Directors
        $voucher = function (User $author, User $director, BudgetLine $line, string $subject, string $payee, array $items, int $sentDaysAgo) use ($flow, $at) {
            $doc = new Document;
            $doc->fill([
                'type' => DocumentType::Voucher, 'subject' => $subject, 'urgency' => Urgency::Normal, 'is_confidential' => false,
                'body' => '<div>Being payment for '.lcfirst($subject).', as per the attached invoice (sample).</div>',
                'addressed_to_id' => $director->id,
                'meta' => ['payee_name' => $payee, 'payee_bank' => 'Sample Bank', 'payee_account' => '00000'.random_int(10000, 99999), 'budget_head' => $line->label(), 'budget_line_id' => $line->id],
            ]);
            $doc->created_by = $doc->composed_by = $author->id;
            $doc->directorate_id = $author->directorate_id;
            $doc->department_id = $author->department_id;
            $doc->budget_line_id = $line->id;
            $doc->save();
            foreach ($items as $n => [$description, $qty, $unit, $price]) {
                $doc->items()->create(['line_no' => $n + 1, 'description' => $description, 'quantity' => $qty, 'unit' => $unit, 'unit_price' => $price, 'amount' => $qty * $price]);
            }
            $doc->update(['total_amount' => collect($items)->sum(fn ($i) => $i[1] * $i[3])]);
            $at($sentDaysAgo, fn () => $flow->send($doc->fresh(), $author, $author, $director, 'Submitted for your approval.'));
            $at($sentDaysAgo - 1, fn () => $flow->approve($doc->fresh(), $director, $director, 'Approved for payment.'));

            return $doc->fresh();
        };
        $pay = fn (Document $v, int $daysAgo, array $data) => $at($daysAgo, fn () => $payments->record($v->fresh(), $data + ['paid_on' => now()->toDateString(), 'method' => 'transfer', 'source_account' => 'KTIRS Main Expenditure Account (sample)'], $accounts));

        // 1. Fuel for enforcement vehicles: paid in full, withholding tax deducted
        $v = $voucher($staffFod, $dirFod, $lines['22020401/FOD'], 'Supply of diesel for enforcement vehicles', 'Sample Petroleum Ltd',
            [['Diesel (litres)', 1000, 'litre', 850]], 42);
        $pay($v, 39, ['gross_amount' => 850000, 'wht' => 42500, 'transaction_reference' => 'TRF'.$year.'1027001']);

        // 2. Electricity: paid in full, no deductions
        $v = $voucher($staffAgs, $dirAgs, $lines['22020201/AGSD'], 'Electricity bill for headquarters, last quarter', 'Sample Electricity Distribution Plc',
            [['Electricity, three months', 3, 'month', 800000]], 26);
        $pay($v, 24, ['gross_amount' => 2400000, 'method' => 'e_payment', 'transaction_reference' => 'REMITA-'.$year.'-55120']);

        // 3. Office furniture: half paid (mobilisation), WHT, VAT and stamp duty deducted
        $v = $voucher($staffAgs, $dirAgs, $lines['23010112/AGSD'], 'Supply of office furniture for the new tax office', 'Sample Furniture Works',
            [['Executive desks', 6, 'piece', 350000], ['Office chairs', 20, 'piece', 120000]], 16);
        $pay($v, 13, ['gross_amount' => 2250000, 'wht' => 112500, 'vat' => 156977, 'stamp_duty' => 22500, 'transaction_reference' => 'TRF'.$year.'1123004',
            'note' => 'Mobilisation, 50%. Balance on delivery (sample).']);

        // 4. Field audit expenses: paid, then reversed (transfer returned), waiting again
        $v = $voucher($staffFod, $dirFod, $lines['22021007/FOD'], 'Logistics for the hotel tax audit team', 'Sample Logistics Enterprises',
            [['Transport and accommodation, 4 weeks', 4, 'week', 75000]], 11);
        $p = $pay($v, 8, ['gross_amount' => 300000, 'transaction_reference' => 'TRF'.$year.'1128002']);
        $at(7, fn () => $payments->reverse($p, 'Transfer returned by the bank: wrong account number. To be paid again once the payee confirms the account (sample).', $accounts));

        // 5 and 6. Waiting for payment
        $voucher($staffFad, $dirFad, $lines['23010113/FAD'], 'Purchase of laptops for the Finance & Accounts Department', 'Sample Computers Ltd',
            [['Laptop computers', 8, 'piece', 750000], ['Laptop bags', 8, 'piece', 25000]], 4);
        $voucher($staffPit, $dirPit, $lines['22020301/PITD'], 'Printing of annual returns forms', 'Sample Print Works',
            [['Annual returns forms (10,000)', 10000, 'copy', 115]], 3);

        // The printing voucher already with the Director of Field Operations is charged to its line
        Document::where('type', DocumentType::Voucher->value)->whereNull('budget_line_id')->where('subject', 'Payment for printing of tax assessment notices')->get()
            ->each(function (Document $d) use ($lines) {
                $d->forceFill(['budget_line_id' => $lines['22020301/FOD']->id, 'meta' => array_merge((array) $d->meta, ['budget_line_id' => $lines['22020301/FOD']->id, 'budget_head' => $lines['22020301/FOD']->label()])])->save();
            });
    }
}
