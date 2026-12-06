<?php

namespace Tests\Feature\Finance;

use App\Enums\BudgetAdjustmentKind;
use App\Enums\DocumentType;
use App\Enums\MovementAction;
use App\Enums\PaymentStatus;
use App\Enums\Rank;
use App\Models\BudgetAllocation;
use App\Models\BudgetLine;
use App\Models\Document;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Finance\BudgetService;
use App\Services\Finance\PaymentService;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Documents\DocumentTestCase;

class FinanceTest extends DocumentTestCase
{
    private User $accounts;

    private BudgetLine $lineA;

    private BudgetLine $lineB;

    private BudgetLine $agency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-06 09:00');
        $this->accounts = $this->userOfRank(Rank::Staff, ['name' => 'Accounts Officer', 'directorate_id' => $this->b->id])->assignRole(Roles::ACCOUNTS);
        $this->lineA = BudgetLine::create(['code' => '22020301', 'name' => 'Printing', 'category' => 'overhead', 'directorate_id' => $this->a->id, 'is_active' => true]);
        $this->lineB = BudgetLine::create(['code' => '22020401', 'name' => 'Fuel', 'category' => 'overhead', 'directorate_id' => $this->b->id, 'is_active' => true]);
        $this->agency = BudgetLine::create(['code' => '22020901', 'name' => 'Training', 'category' => 'overhead', 'directorate_id' => null, 'is_active' => true]);
        foreach ([$this->lineA, $this->lineB, $this->agency] as $line) {
            $this->budget()->setAllocation($line, 2026, 1_000_000, $this->accounts);
        }
    }

    private function budget(): BudgetService
    {
        return app(BudgetService::class);
    }

    /** A voucher from Staff A charged to $line, approved by Director A. */
    private function approvedVoucher(float $amount = 600_000, ?BudgetLine $line = null, ?User $author = null): Document
    {
        $author ??= $this->staffA;
        $line ??= $this->lineA;
        $doc = $this->draft($author, ['type' => DocumentType::Voucher, 'subject' => 'Printing of notices', 'addressed_to_id' => $this->dirA->id,
            'meta' => ['payee_name' => 'Sample Printers', 'payee_bank' => 'Sample Bank', 'payee_account' => '0123456789', 'budget_line_id' => $line->id]]);
        $doc->forceFill(['budget_line_id' => $line->id, 'total_amount' => $amount])->save();
        $doc->items()->create(['line_no' => 1, 'description' => 'Notices', 'quantity' => 1, 'unit_price' => $amount, 'amount' => $amount]);
        $this->flow()->send($doc, $author, $author, $this->dirA, 'For approval.');
        $this->flow()->approve($doc->fresh(), $this->dirA, $this->dirA, 'Approved.');

        return $doc->fresh();
    }

    private function payPayload(array $overrides = []): array
    {
        return array_merge(['paid_on' => '2026-12-06', 'method' => 'transfer', 'transaction_reference' => 'TRF001', 'gross_amount' => '200000'], $overrides);
    }

    public function test_budget_figures_follow_adjustments_virements_commitments_and_payments(): void
    {
        $this->budget()->adjust($this->lineA, 2026, BudgetAdjustmentKind::Supplementary, 200_000, 'APP/1', null, $this->accounts);
        $this->budget()->virement($this->lineA, $this->lineB, 2026, 100_000, 'APP/2', null, $this->accounts);
        $voucher = $this->approvedVoucher(300_000);
        app(PaymentService::class)->record($voucher, $this->payPayload(['gross_amount' => 120_000]), $this->accounts);

        $f = $this->budget()->line($this->lineA, 2026);
        $this->assertEquals([1_000_000.0, 100_000.0, 1_100_000.0, 180_000.0, 120_000.0, 800_000.0],
            [$f['allocation'], $f['adjustments'], $f['revised'], $f['committed'], $f['paid'], $f['available']]);
        $this->assertSame(1_100_000.0, $this->budget()->line($this->lineB, 2026)['revised']);

        // A reduction or a virement is never more than what is left; the budget is never set below what is used
        foreach ([
            fn () => $this->budget()->adjust($this->lineA, 2026, BudgetAdjustmentKind::Reduction, 900_000, 'APP/3', null, $this->accounts),
            fn () => $this->budget()->virement($this->lineA, $this->lineB, 2026, 900_000, 'APP/4', null, $this->accounts),
            fn () => $this->budget()->setAllocation($this->lineA, 2026, 100_000, $this->accounts),
        ] as $refused) {
            try {
                $refused();
                $this->fail('expected a refusal');
            } catch (ValidationException) {
            }
        }
        $this->assertSame(800_000.0, $this->budget()->line($this->lineA, 2026)['available']);
    }

    public function test_a_voucher_is_charged_to_a_budget_line_of_its_department(): void
    {
        $payload = $this->composePayload(['type' => 'voucher', 'body' => '', 'items' => [['description' => 'Notices', 'quantity' => '1', 'unit_price' => '50000']],
            'meta' => ['payee_name' => 'Sample Printers', 'payee_account' => '0123456789']]);
        $this->actingAs($this->staffA)->get(route('documents.create', ['type' => 'voucher']))->assertOk()
            ->assertSee('22020301 Printing')->assertSee('22020901 Training')->assertDontSee('22020401 Fuel');

        $this->actingAs($this->staffA)->post(route('documents.store'), $payload)->assertSessionHasErrors('meta.budget_line_id');
        $payload['meta']['budget_line_id'] = $this->lineB->id;
        $this->actingAs($this->staffA)->post(route('documents.store'), $payload)->assertSessionHasErrors('meta.budget_line_id');
        $payload['meta']['budget_line_id'] = $this->lineA->id;
        $this->actingAs($this->staffA)->post(route('documents.store'), $payload)->assertSessionHasNoErrors();

        $doc = Document::where('status', '!=', 'draft')->sole();
        $this->assertSame($this->lineA->id, $doc->budget_line_id);
        $this->assertSame($this->lineA->label(), $doc->meta['budget_head']);
        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertOk()->assertSee('Budget line')->assertSee('₦1,000,000.00');
    }

    public function test_final_approval_sends_the_voucher_to_finance(): void
    {
        Notification::fake();
        $voucher = $this->approvedVoucher();

        $this->assertSame(PaymentStatus::Awaiting, $voucher->pay_status);
        Notification::assertSentTo($this->accounts, OfficeNotice::class, fn ($n) => str_contains($n->toArray($this->accounts)['headline'], 'please pay'));
        $this->assertSame(600_000.0, $this->budget()->line($this->lineA, 2026)['committed']);
        $this->actingAs($this->accounts)->get(route('finance.payments.index'))->assertOk()->assertSee($voucher->reference)->assertSee('Record payment');
        $this->actingAs($this->staffA)->get(route('documents.show', $voucher))->assertSee('With Finance &amp; Accounts', false)->assertSee('Waiting for payment');
    }

    public function test_block_setting_refuses_an_approval_that_overspends_the_line(): void
    {
        Setting::put('budget_control', 'block');
        $doc = $this->draft($this->staffA, ['type' => DocumentType::Voucher, 'subject' => 'Big', 'addressed_to_id' => $this->dirA->id, 'meta' => ['payee_name' => 'X']]);
        $doc->forceFill(['budget_line_id' => $this->lineA->id, 'total_amount' => 1_500_000])->save();
        $this->flow()->send($doc, $this->staffA, $this->staffA, $this->dirA);

        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'approve', 'signing_secret' => 'Password123'])->assertSessionHasErrors('action');
        $this->assertNull($doc->fresh()->pay_status);

        Setting::put('budget_control', 'warn');
        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertSee('Over budget.');
        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'approve', 'signing_secret' => 'Password123'])->assertSessionHasNoErrors();
        $this->assertSame(PaymentStatus::Awaiting, $doc->fresh()->pay_status);
        $this->assertSame(-500_000.0, $this->budget()->line($this->lineA, 2026)['available']);
    }

    public function test_finance_records_part_payments_reverses_and_closes(): void
    {
        Notification::fake();
        $voucher = $this->approvedVoucher(600_000);
        $this->actingAs($this->accounts)->get(route('finance.payments.create', $voucher))->assertOk()->assertSee('600,000.00');

        // Checks on the amount, the deductions and the date
        $this->actingAs($this->accounts)->post(route('finance.payments.store', $voucher), $this->payPayload(['gross_amount' => '700000']))->assertSessionHasErrors('gross_amount');
        $this->actingAs($this->accounts)->post(route('finance.payments.store', $voucher), $this->payPayload(['wht' => '150000', 'vat' => '60000']))->assertSessionHasErrors('wht');
        $this->actingAs($this->accounts)->post(route('finance.payments.store', $voucher), $this->payPayload(['paid_on' => '2026-12-07']))->assertSessionHasErrors('paid_on');

        $this->actingAs($this->accounts)->post(route('finance.payments.store', $voucher), $this->payPayload([
            'wht' => '10000', 'stamp_duty' => '2000', 'attachments' => [UploadedFile::fake()->create('advice.pdf', 20, 'application/pdf')],
        ]))->assertSessionHasNoErrors();
        $first = Payment::sole();
        $this->assertSame('KTIRS/FIN/PAY/2026/0001', $first->number);
        $this->assertSame('188000.00', $first->net_amount);
        $this->assertSame(PaymentStatus::PartPaid, $voucher->fresh()->pay_status);
        $this->assertCount(1, $first->attachments);
        $this->assertTrue($voucher->movements()->where('action', MovementAction::Paid->value)->exists());
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => str_contains($n->toArray($this->staffA)['headline'], 'Payment made'));

        $this->actingAs($this->accounts)->post(route('finance.payments.store', $voucher), $this->payPayload(['gross_amount' => '400000', 'transaction_reference' => 'TRF002']))->assertSessionHasNoErrors();
        $this->assertSame(PaymentStatus::Paid, $voucher->fresh()->pay_status);
        $this->actingAs($this->accounts)->get(route('finance.payments.create', $voucher))->assertForbidden();

        // A reversal reopens the voucher; closing it ends the commitment
        $second = Payment::latest('id')->first();
        $this->actingAs($this->accounts)->post(route('finance.payments.reverse', $second), ['reason' => 'Transfer returned.'])->assertSessionHasNoErrors();
        $this->assertSame(PaymentStatus::PartPaid, $voucher->fresh()->pay_status);
        $this->assertSame(400_000.0, $this->budget()->line($this->lineA, 2026)['committed']);
        $this->assertSame(200_000.0, $this->budget()->line($this->lineA, 2026)['paid']);

        $this->actingAs($this->accounts)->post(route('finance.payments.close', $voucher), ['reason' => 'Supplier withdrew.'])->assertRedirect();
        $this->assertSame(PaymentStatus::Closed, $voucher->fresh()->pay_status);
        $this->assertSame(0.0, $this->budget()->line($this->lineA, 2026)['committed']);
        $this->assertSame(800_000.0, $this->budget()->line($this->lineA, 2026)['available']);

        $this->actingAs($this->accounts)->get(route('finance.payments.show', $second))->assertOk()->assertSee('Reversed')->assertSee('Transfer returned.');
        $this->actingAs($this->accounts)->get(route('finance.payments.pdf', $first))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->accounts)->get(route('finance.payments.attachment', [$first, $first->attachments->first()]))->assertOk();
    }

    public function test_finance_does_not_pay_its_own_voucher_and_others_cannot_record(): void
    {
        $own = $this->approvedVoucher(100_000, $this->agency, $this->accounts->forceFill(['directorate_id' => $this->a->id]));
        $this->actingAs($this->accounts)->get(route('finance.payments.create', $own))->assertForbidden();
        $this->actingAs($this->accounts)->post(route('finance.payments.store', $own), $this->payPayload(['gross_amount' => '100000']))->assertForbidden();

        $voucher = $this->approvedVoucher();
        $this->actingAs($this->dirA)->get(route('finance.payments.create', $voucher))->assertForbidden();
        $this->actingAs($this->dirA)->post(route('finance.payments.store', $voucher), $this->payPayload())->assertForbidden();
        $this->assertSame(0, Payment::count());
    }

    public function test_who_sees_finance(): void
    {
        $voucher = $this->approvedVoucher();
        $payment = app(PaymentService::class)->record($voucher, $this->payPayload(), $this->accounts);

        foreach (['finance.payments.index', 'finance.budget.index', 'finance.reports'] as $route) {
            $this->actingAs($this->staffA)->get(route($route))->assertForbidden();
        }
        $this->actingAs($this->staffA)->get(route('dashboard'))->assertDontSee('Finance reports');

        // A Director sees the budget and payments of the department, not of others
        $this->actingAs($this->dirA)->get(route('finance.budget.index'))->assertOk()->assertSee('Printing')->assertDontSee('Fuel')->assertDontSee('Add a budget line');
        $this->actingAs($this->dirA)->get(route('finance.budget.show', $this->lineB))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('finance.payments.show', $payment))->assertOk();
        $this->actingAs($this->dirB)->get(route('finance.payments.show', $payment))->assertForbidden();
        $this->actingAs($this->dirB)->get(route('finance.payments.index'))->assertOk()->assertDontSee($voucher->reference);
        $this->actingAs($this->dirA)->put(route('finance.budget.allocate', $this->lineA), ['year' => 2026, 'amount' => 5])->assertForbidden();

        // The ED over both, the EC and an auditor see everything; only Finance changes it
        $this->actingAs($this->ed)->get(route('finance.budget.index'))->assertOk()->assertSee('Printing')->assertSee('Fuel');
        $this->actingAs($this->ec)->get(route('finance.payments.index'))->assertOk()->assertSee($payment->number)->assertDontSee('Record payment');
        $auditor = $this->userOfRank(Rank::Staff)->assignRole(Roles::AUDITOR);
        $this->actingAs($auditor)->get(route('finance.budget.index'))->assertOk()->assertSee('Training')->assertDontSee('Add a budget line');
        $this->actingAs($auditor)->get(route('finance.payments.show', $payment))->assertOk()->assertDontSee('Reverse this payment');
    }

    public function test_finance_manages_lines_and_budget_changes(): void
    {
        $this->actingAs($this->accounts)->post(route('finance.budget.lines.store'), ['code' => '23010113', 'name' => 'Computers', 'category' => 'capital', 'directorate_id' => $this->a->id, 'year' => 2026, 'amount' => '3000000'])
            ->assertRedirect();
        $line = BudgetLine::where('code', '23010113')->sole();
        $this->assertSame(3_000_000.0, $this->budget()->line($line, 2026)['allocation']);
        $this->actingAs($this->accounts)->post(route('finance.budget.lines.store'), ['code' => '23010113', 'name' => 'Again', 'category' => 'capital', 'directorate_id' => $this->a->id])
            ->assertSessionHasErrors('code');

        $this->actingAs($this->accounts)->post(route('finance.budget.adjust', $line), ['year' => 2026, 'kind' => 'supplementary', 'amount' => '500000'])->assertSessionHasErrors('reference');
        $this->actingAs($this->accounts)->post(route('finance.budget.adjust', $line), ['year' => 2026, 'kind' => 'virement', 'amount' => '500000', 'reference' => 'APP/9'])->assertSessionHasErrors('to_line_id');
        $this->actingAs($this->accounts)->post(route('finance.budget.adjust', $line), ['year' => 2026, 'kind' => 'virement', 'to_line_id' => $this->lineA->id, 'amount' => '500000', 'reference' => 'APP/9'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->accounts)->put(route('finance.budget.allocate', $line), ['year' => 2026, 'amount' => '2500000'])->assertSessionHasNoErrors();
        $this->assertSame(2_000_000.0, $this->budget()->line($line, 2026)['revised']);
        $this->assertSame(1_500_000.0, $this->budget()->line($this->lineA, 2026)['revised']);

        $this->actingAs($this->accounts)->get(route('finance.budget.show', $line))->assertOk()->assertSee('Virement out')->assertSee('APP/9')->assertSee('22020301 Printing');
        $this->actingAs($this->accounts)->put(route('finance.budget.lines.update', $line), ['code' => '23010113', 'name' => 'Computers', 'category' => 'capital', 'directorate_id' => $this->a->id, 'is_active' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($line->fresh()->is_active);
    }

    public function test_budget_import_checks_every_row_then_saves(): void
    {
        $bad = "code,name,category,department_code,year,amount\n22020301,Printing,overhead,DIRA,2026,2000000\n,No code,stuff,NOPE,26,abc\n";
        $this->actingAs($this->accounts)->post(route('finance.budget.import.store'), ['file' => UploadedFile::fake()->createWithContent('b.csv', $bad)])
            ->assertOk()->assertSee('code is required')->assertSee('category must be one of')->assertSee('NOPE');
        $this->assertSame(1_000_000.0, $this->budget()->line($this->lineA, 2026)['allocation']);

        $good = "code,name,category,department_code,year,amount\n22020301,Printing and stationery,overhead,DIRA,2026,\"2,000,000\"\n21010101,Salaries,personnel,,2026,90000000\n";
        $this->actingAs($this->accounts)->post(route('finance.budget.import.store'), ['file' => UploadedFile::fake()->createWithContent('b.csv', $good)])
            ->assertRedirect(route('finance.budget.index'));
        $this->assertSame('Printing and stationery', $this->lineA->fresh()->name);
        $this->assertSame(2_000_000.0, $this->budget()->line($this->lineA, 2026)['allocation']);
        $this->assertNull(BudgetLine::where('code', '21010101')->sole()->directorate_id);
        $this->assertSame(4, BudgetAllocation::count());

        $this->assertStringContainsString('Printing and stationery', $this->actingAs($this->accounts)->get(route('finance.budget.template'))->streamedContent());
        $this->actingAs($this->dirA)->get(route('finance.budget.import'))->assertForbidden();
    }

    public function test_reports_show_and_export(): void
    {
        Notification::fake(); // keeps voucher amounts out of the notification bell
        $voucher = $this->approvedVoucher();
        app(PaymentService::class)->record($voucher, $this->payPayload(['wht' => '10000', 'vat' => '5000']), $this->accounts);
        $this->approvedVoucher(50_000, $this->agency);

        foreach (['budget' => 'Printing', 'departments' => 'Directorate A', 'payments' => 'Sample Printers', 'outstanding' => $voucher->reference, 'deductions' => '10,000.00', 'monthly' => 'December'] as $report => $see) {
            $this->actingAs($this->accounts)->get(route('finance.reports', ['report' => $report, 'from' => '2026-12-01']))->assertOk()->assertSee($see);
        }
        $csv = $this->actingAs($this->accounts)->get(route('finance.reports', ['report' => 'budget', 'export' => 'csv']));
        $csv->assertOk();
        $this->assertStringContainsString('22020301', $csv->streamedContent());
        $this->actingAs($this->accounts)->get(route('finance.reports', ['report' => 'payments', 'export' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Agency-wide and category filters; a Director sees only the department
        $this->actingAs($this->accounts)->get(route('finance.reports', ['report' => 'outstanding', 'department' => 'agency']))->assertSee('22020901')->assertSee('50,000.00')->assertDontSee('600,000.00');
        $this->actingAs($this->dirB)->get(route('finance.reports', ['report' => 'budget']))->assertOk()->assertSee('Fuel')->assertDontSee('Printing');
        $this->actingAs($this->accounts)->get(route('finance.reports', ['report' => 'nope']))->assertNotFound();
    }

    public function test_dashboard_and_sidebar_show_finance(): void
    {
        $this->approvedVoucher(250_000);

        $this->actingAs($this->accounts)->get(route('dashboard'))->assertOk()
            ->assertSee('Finance &amp; Accounts', false)->assertSee('Approved vouchers waiting for payment')->assertSee('₦250,000')->assertSee('Finance reports');
        $this->actingAs($this->dirA)->get(route('dashboard'))->assertOk()->assertSee('Approved vouchers waiting for payment');
        $this->actingAs($this->staffA)->get(route('dashboard'))->assertOk()->assertDontSee('Approved vouchers waiting for payment');
    }
}
