<?php

namespace Tests\Feature\TaxAdmin;

use App\Enums\AssessmentStatus;
use App\Enums\BankLineStatus;
use App\Enums\ObjectionStatus;
use App\Enums\Rank;
use App\Enums\RefundStatus;
use App\Enums\TccStatus;
use App\Models\Assessment;
use App\Models\BankLine;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\RevenueCentre;
use App\Models\TaxCollection;
use App\Models\TaxHead;
use App\Models\Taxpayer;
use App\Models\TccApplication;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\TaxAdmin\AssessmentService;
use App\Services\TaxAdmin\ReconciliationService;
use App\Services\TaxAdmin\RefundService;
use App\Services\TaxAdmin\TccService;
use App\Support\Roles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Directorate A stands in for Personal Income Tax (its Director is the manager; its office at
 * headquarters is "PITD"). Directorate B runs an area office ("ARO-T") whose Controller is a head
 * of unit; Staff A is a tax officer at headquarters, the field officer at the area office's
 * assessment desk. Staff A2 has no role.
 */
class TaxAdminTest extends DocumentTestCase
{
    private User $officer;

    private User $fieldOfficer;

    private User $controller;

    private User $accountant;

    private User $finance;

    private RevenueCentre $hq;

    private RevenueCentre $area;

    private TaxHead $da;

    private TaxHead $paye;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-06 09:00');
        config(['eoffice.tax_admin_department' => 'DIRA']);
        $this->hq = RevenueCentre::create(['code' => 'PITD', 'name' => 'Personal Income Tax (HQ)', 'directorate_id' => $this->a->id, 'is_active' => true]);
        $unit = Department::factory()->create(['directorate_id' => $this->b->id, 'name' => 'Test Area Office', 'abbreviation' => 'ARO-T']);
        $desk = Department::factory()->create(['directorate_id' => $this->b->id, 'name' => 'Test – Assessment', 'abbreviation' => 'T-ASM', 'parent_id' => $unit->id]);
        $this->area = RevenueCentre::create(['code' => 'ARO-T', 'name' => 'Test Area Revenue Office', 'directorate_id' => $this->b->id, 'department_id' => $unit->id, 'is_active' => true]);
        $this->controller = $this->userOfRank(Rank::HeadOfDepartment, ['name' => 'Area Controller', 'directorate_id' => $this->b->id, 'department_id' => $unit->id]);
        $unit->update(['head_user_id' => $this->controller->id]);
        $this->officer = $this->staffA->assignRole(Roles::TAX_OFFICER);
        $this->fieldOfficer = $this->userOfRank(Rank::Staff, ['name' => 'Field Officer', 'directorate_id' => $this->b->id, 'department_id' => $desk->id])->assignRole(Roles::TAX_OFFICER);
        $this->accountant = $this->userOfRank(Rank::Staff, ['name' => 'Revenue Accountant', 'directorate_id' => $this->b->id])->assignRole(Roles::REVENUE_ACCOUNTING);
        $this->finance = $this->userOfRank(Rank::Staff, ['name' => 'Accounts Officer', 'directorate_id' => $this->b->id])->assignRole(Roles::ACCOUNTS);
        $this->da = TaxHead::create(['code' => 'DA', 'name' => 'Direct Assessment', 'category' => 'tax', 'sort_order' => 1, 'is_active' => true]);
        $this->paye = TaxHead::create(['code' => 'PAYE', 'name' => 'PAYE', 'category' => 'tax', 'sort_order' => 2, 'is_active' => true]);
    }

    private function taxpayer(?RevenueCentre $office = null, array $overrides = []): Taxpayer
    {
        $office ??= $this->hq;

        return app(AssessmentService::class)->saveTaxpayer(null, array_merge([
            'tin' => 'kt-'.random_int(100000, 999999), 'name' => 'Sample Traders Ltd', 'type' => 'business', 'revenue_centre_id' => $office->id,
        ], $overrides), $office->is($this->area) ? $this->fieldOfficer : $this->officer);
    }

    private function issued(Taxpayer $taxpayer, float $amount = 500000, int $year = 2025): Assessment
    {
        $a = app(AssessmentService::class)->create([
            'taxpayer_id' => $taxpayer->id, 'tax_head_id' => $this->da->id, 'kind' => 'self', 'year' => $year, 'income' => $amount * 10, 'amount' => $amount,
            'revenue_centre_id' => $taxpayer->revenue_centre_id,
        ], $taxpayer->revenue_centre_id === $this->area->id ? $this->fieldOfficer : $this->officer);
        app(AssessmentService::class)->issue($a, $this->dirA);

        return $a->fresh();
    }

    private function receiptsCsv(array $rows): UploadedFile
    {
        $lines = [implode(',', ReconciliationService::RECEIPT_COLUMNS)];
        foreach ($rows as $r) {
            $lines[] = implode(',', array_map(fn ($c) => $r[$c] ?? '', ReconciliationService::RECEIPT_COLUMNS));
        }

        return UploadedFile::fake()->createWithContent('receipts.csv', implode("\n", $lines)."\n");
    }

    public function test_tax_auditors_read_the_taxpayer_register_but_not_the_rest_of_tax_administration(): void
    {
        $taxpayer = $this->taxpayer($this->area, ['name' => 'Kankia Mills Ltd']);
        $a = $this->issued($taxpayer);
        $auditor = $this->userOfRank(Rank::Staff, ['directorate_id' => Directorate::factory()->create()->id])->assignRole(Roles::TAX_AUDITOR);

        $this->actingAs($auditor)->get(route('tax-admin.taxpayers.index'))->assertOk()->assertSee('Kankia Mills Ltd');
        $this->get(route('tax-admin.taxpayers.show', $taxpayer))->assertOk()->assertSee($a->number)
            ->assertDontSee(route('tax-admin.assessments.show', $a), false)->assertDontSee('Edit details');
        $this->get(route('tax-admin.assessments.show', $a))->assertForbidden();
        $this->get(route('tax-admin.taxpayers.edit', $taxpayer))->assertForbidden();
        $this->get(route('dashboard'))->assertSee(route('tax-admin.taxpayers.index'), false);
        $this->assertDatabaseHas('activity_log', ['event' => 'taxpayer_viewed', 'causer_id' => $auditor->id]);

        $this->actingAs($this->staffA2)->get(route('tax-admin.taxpayers.index'))->assertForbidden();
    }

    public function test_assessments_are_drafted_by_officers_issued_by_managers_and_scoped_by_office(): void
    {
        $taxpayer = $this->taxpayer();
        $this->assertSame(strtoupper($taxpayer->tin), $taxpayer->tin);

        $this->actingAs($this->officer)->post(route('tax-admin.assessments.store'), [
            'taxpayer_id' => $taxpayer->id, 'tax_head_id' => $this->da->id, 'kind' => 'boj', 'year' => 2025, 'amount' => 750000, 'revenue_centre_id' => $this->hq->id,
            'basis' => 'Estimated turnover.',
        ])->assertRedirect();
        $a = Assessment::sole();
        $this->assertSame(AssessmentStatus::Draft, $a->status);
        $this->assertStringStartsWith('KTIRS/DIRA/ASM/2026/', $a->number);

        // The officer cannot issue; nor can the head of another office
        $this->actingAs($this->officer)->post(route('tax-admin.assessments.issue', $a))->assertForbidden();
        $this->actingAs($this->controller)->post(route('tax-admin.assessments.issue', $a))->assertForbidden();
        $this->actingAs($this->dirA)->post(route('tax-admin.assessments.issue', $a))->assertRedirect();
        $a->refresh();
        $this->assertSame(AssessmentStatus::Issued, $a->status);
        $this->assertSame('2027-01-05', $a->due_on->toDateString());
        $this->actingAs($this->officer)->get(route('tax-admin.assessments.notice', $a))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Area office staff do not see headquarters' taxpayers; people without a role see nothing
        $this->actingAs($this->fieldOfficer)->get(route('tax-admin.assessments.show', $a))->assertForbidden();
        $this->actingAs($this->fieldOfficer)->get(route('tax-admin.taxpayers.index'))->assertOk()->assertDontSee('Sample Traders Ltd');
        $this->actingAs($this->staffA2)->get(route('tax-admin.assessments.index'))->assertForbidden();
        $this->actingAs($this->ed)->get(route('tax-admin.assessments.index'))->assertOk()->assertSee($a->number);
        $this->actingAs($this->accountant)->get(route('tax-admin.assessments.show', $a))->assertOk()->assertDontSee('Withdraw the assessment');

        // An issued assessment is not edited; the manager withdraws it
        $this->actingAs($this->officer)->get(route('tax-admin.assessments.edit', $a))->assertForbidden();
        $this->actingAs($this->officer)->post(route('tax-admin.assessments.withdraw', $a), ['reason' => 'Raised in error'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('tax-admin.assessments.withdraw', $a), ['reason' => 'Raised in error'])->assertRedirect();
        $this->assertSame(AssessmentStatus::Withdrawn, $a->fresh()->status);

        // The area office's Controller issues its assessments
        $local = $this->taxpayer($this->area, ['name' => 'Area Grains', 'tin' => null]);
        $draft = app(AssessmentService::class)->create(['taxpayer_id' => $local->id, 'tax_head_id' => $this->da->id, 'kind' => 'self', 'year' => 2025, 'amount' => 100000, 'revenue_centre_id' => $this->area->id], $this->fieldOfficer);
        $this->actingAs($this->controller)->post(route('tax-admin.assessments.issue', $draft))->assertRedirect();
        $this->assertSame(AssessmentStatus::Issued, $draft->fresh()->status);
        $this->expectException(AuthorizationException::class);
        app(AssessmentService::class)->create(['taxpayer_id' => $local->id, 'tax_head_id' => $this->da->id, 'kind' => 'self', 'year' => 2025, 'amount' => 1, 'revenue_centre_id' => $this->area->id], $this->officer);
    }

    public function test_objection_partly_upheld_revises_the_assessment_and_carries_its_payments(): void
    {
        Notification::fake();
        $taxpayer = $this->taxpayer();
        $a = $this->issued($taxpayer, 1000000);
        TaxCollection::create(['receipt_number' => 'R-1', 'paid_on' => '2026-12-02', 'payer_name' => $taxpayer->name, 'taxpayer_id' => $taxpayer->id, 'tax_head_id' => $this->da->id,
            'revenue_centre_id' => $this->hq->id, 'bank' => 'Bank', 'amount' => 200000, 'assessment_id' => $a->id, 'created_by' => $this->accountant->id]);

        $this->actingAs($this->officer)->post(route('tax-admin.objections.store', $a), ['received_on' => '2026-12-06', 'grounds' => 'Turnover overstated.', 'amount_disputed' => 600000])->assertRedirect();
        $o = $a->objections()->sole();
        $this->assertFalse($o->late);
        $this->assertSame(AssessmentStatus::Objected, $a->fresh()->status);
        Notification::assertSentTo($this->dirA, OfficeNotice::class);

        $this->actingAs($this->officer)->post(route('tax-admin.objections.decide', $o), ['outcome' => 'upheld', 'decision' => 'x'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('tax-admin.objections.decide', $o), ['outcome' => 'partly_upheld', 'decision' => 'Accounts accepted in part.', 'revised_amount' => 1200000])
            ->assertSessionHasErrors('revised_amount');
        $this->actingAs($this->dirA)->post(route('tax-admin.objections.decide', $o), ['outcome' => 'partly_upheld', 'decision' => 'Accounts accepted in part.', 'revised_amount' => 700000])->assertRedirect();

        $o->refresh();
        $this->assertSame(ObjectionStatus::PartlyUpheld, $o->status);
        $this->assertSame(AssessmentStatus::Revised, $a->fresh()->status);
        $revised = $o->revised;
        $this->assertSame(AssessmentStatus::Issued, $revised->status);
        $this->assertSame($a->id, $revised->supersedes_id);
        $this->assertEquals(500000, $revised->balance(), 'the ₦200,000 paid on the original counts against the revision');
        Notification::assertSentTo($this->officer, OfficeNotice::class);

        // A late objection is marked late; refused, then appealed
        $b = $this->issued($taxpayer, 300000, 2024);
        $this->travel(40)->days();
        $late = app(AssessmentService::class)->receiveObjection($b, ['received_on' => today()->toDateString(), 'grounds' => 'Late.'], $this->officer);
        $this->assertTrue($late->late);
        app(AssessmentService::class)->decideObjection($late, ObjectionStatus::Refused, ['decision' => 'No new facts.'], $this->dirA);
        $this->assertSame(AssessmentStatus::Issued, $b->fresh()->status);
        $this->actingAs($this->dirA)->post(route('tax-admin.objections.appeal', $late), ['note' => 'TAT/KT/1/2027'])->assertRedirect();
        $this->assertSame(ObjectionStatus::Appealed, $late->fresh()->status);
    }

    public function test_receipts_and_bank_statements_are_imported_and_matched(): void
    {
        $taxpayer = $this->taxpayer(overrides: ['tin' => 'KT-1']);
        $a = $this->issued($taxpayer, 400000);
        $good = [
            ['receipt_number' => 'R-1', 'paid_on' => '2026-12-01', 'payer_name' => 'Sample Traders Ltd', 'tin' => 'KT-1', 'tax_head' => 'DA', 'office_code' => 'PITD', 'bank' => 'Bank A', 'payment_reference' => 'T1', 'amount' => '400000', 'assessment_number' => $a->number],
            ['receipt_number' => 'R-2', 'paid_on' => '2026-12-02', 'payer_name' => 'Walk-in Payer', 'tax_head' => 'PAYE', 'office_code' => 'ARO-T', 'bank' => 'Bank A', 'payment_reference' => 'T2', 'amount' => '50000'],
            ['receipt_number' => 'R-3', 'paid_on' => '02/12/2026', 'payer_name' => 'Market Union', 'tax_head' => 'DA', 'office_code' => 'PITD', 'mda' => 'Ministry of Commerce', 'bank' => 'Bank A', 'amount' => '75000'],
            ['receipt_number' => 'R-4', 'paid_on' => '2026-12-03', 'payer_name' => 'Two Part', 'tax_head' => 'DA', 'office_code' => 'PITD', 'bank' => 'Bank A', 'amount' => '10000'],
            ['receipt_number' => 'R-5', 'paid_on' => '2026-12-03', 'payer_name' => 'Two Part', 'tax_head' => 'DA', 'office_code' => 'PITD', 'bank' => 'Bank A', 'amount' => '15000'],
        ];

        // Only Revenue Accounting imports; a bad row stops the whole file
        $this->actingAs($this->officer)->post(route('revenue.collections.import.store'), ['file' => $this->receiptsCsv($good)])->assertForbidden();
        $bad = $good;
        $bad[1]['tax_head'] = 'XX';
        $this->actingAs($this->accountant)->post(route('revenue.collections.import.store'), ['file' => $this->receiptsCsv($bad)])->assertOk()->assertSee('is not a tax head code');
        $this->assertSame(0, TaxCollection::count());
        $this->actingAs($this->accountant)->post(route('revenue.collections.import.store'), ['file' => $this->receiptsCsv($good)])->assertRedirect();
        $this->assertSame(5, TaxCollection::count());
        $this->assertSame(0.0, $a->fresh()->balance());
        $this->assertSame($taxpayer->id, TaxCollection::where('receipt_number', 'R-1')->value('taxpayer_id'));
        $this->actingAs($this->accountant)->post(route('revenue.collections.import.store'), ['file' => $this->receiptsCsv($good)])->assertSessionHas('status', fn ($s) => str_contains($s, '5 were already imported'));

        // A statement: by reference (T1), by amount and date (R-2: no matching reference), one credit for two receipts (by hand), a transfer, a debit
        $statement = implode("\n", ['value_date,reference,narration,amount', '2026-12-01,T1,SAMPLE TRADERS,400000', '2026-12-03,NIP/1,WALK IN,50000', '2026-12-04,NIP/2,TWO PART,25000',
            '2026-12-04,INT/9,TRANSFER,999000', '2026-12-04,CHG,CHARGES,-500', '2026-12-05,NIP/3,UNKNOWN,75000', '2026-12-05,NIP/4,UNKNOWN AGAIN,75000'])."\n";
        $this->actingAs($this->accountant)->post(route('revenue.bank.import.store'), ['bank' => 'Bank A', 'account' => '0001', 'file' => UploadedFile::fake()->createWithContent('s.csv', $statement)])
            ->assertSessionHas('status', fn ($s) => str_contains($s, '6 credit(s) imported') && str_contains($s, '1 debit(s) left out') && str_contains($s, '2 matched automatically'));
        $this->assertSame(BankLineStatus::Matched, BankLine::where('reference', 'T1')->sole()->status);
        $this->assertSame(BankLine::where('reference', 'NIP/1')->value('id'), TaxCollection::where('receipt_number', 'R-2')->value('bank_line_id'));
        $this->assertSame(BankLineStatus::Unmatched, BankLine::where('reference', 'NIP/3')->sole()->status, 'two credits fit R-3: left for a person to match');

        // Re-importing the same statement adds nothing
        $this->actingAs($this->accountant)->post(route('revenue.bank.import.store'), ['bank' => 'Bank A', 'account' => '0001', 'file' => UploadedFile::fake()->createWithContent('s.csv', $statement)]);
        $this->assertSame(6, BankLine::count());

        $two = BankLine::where('reference', 'NIP/2')->sole();
        $ids = TaxCollection::whereIn('receipt_number', ['R-4', 'R-5'])->pluck('id')->all();
        $this->actingAs($this->accountant)->post(route('revenue.bank.match', $two), ['receipts' => [$ids[0]]])->assertSessionHasErrors('receipts');
        $this->actingAs($this->officer)->post(route('revenue.bank.match', $two), ['receipts' => $ids])->assertForbidden();
        $this->actingAs($this->accountant)->post(route('revenue.bank.match', $two), ['receipts' => $ids])->assertRedirect();
        $this->assertSame(BankLineStatus::Matched, $two->fresh()->status);
        $this->actingAs($this->accountant)->post(route('revenue.bank.unmatch', $two))->assertRedirect();
        $this->assertSame(0, TaxCollection::where('bank_line_id', $two->id)->count());

        $transfer = BankLine::where('reference', 'INT/9')->sole();
        $this->actingAs($this->accountant)->post(route('revenue.bank.exclude', $transfer), ['reason' => 'Internal transfer'])->assertRedirect();
        $this->assertSame(BankLineStatus::Excluded, $transfer->fresh()->status);

        // Pages: the accountant sees the reconciliation; the officer sees receipts for their office only, not the bank
        $this->actingAs($this->accountant)->get(route('revenue.bank.index', ['from' => '2026-12-01']))->assertOk()->assertSee('NIP/3');
        $this->actingAs($this->accountant)->get(route('revenue.bank.show', BankLine::where('reference', 'NIP/3')->sole()))->assertOk()->assertSee('R-3');
        $this->actingAs($this->fieldOfficer)->get(route('revenue.bank.index'))->assertForbidden();
        foreach (['receipts', 'mda', 'reconciliation'] as $report) {
            $this->actingAs($this->accountant)->get(route('revenue.reports', ['report' => $report, 'year' => 2026, 'from' => 12, 'to' => 12]))->assertOk();
        }
        $this->actingAs($this->accountant)->get(route('revenue.reports', ['report' => 'mda', 'year' => 2026, 'from' => 12, 'to' => 12]))->assertSee('Ministry of Commerce');
        $this->actingAs($this->accountant)->get(route('revenue.reports', ['report' => 'reconciliation', 'year' => 2026, 'from' => 12, 'to' => 12, 'export' => 'csv']))->assertOk();
    }

    public function test_tcc_file_is_assessed_adjusted_circulated_approved_and_its_number_recorded(): void
    {
        Notification::fake();
        Storage::fake('local');
        $colleague = $this->userOfRank(Rank::Staff, ['name' => 'Second Officer', 'directorate_id' => $this->a->id])->assignRole(Roles::TAX_OFFICER);
        $taxpayer = $this->taxpayer(overrides: ['name' => 'Clean Payer Ltd']);
        $a = $this->issued($taxpayer, 120000, 2025);
        TaxCollection::create(['receipt_number' => 'R-9', 'paid_on' => '2026-11-02', 'payer_name' => $taxpayer->name, 'taxpayer_id' => $taxpayer->id, 'tax_head_id' => $this->da->id,
            'revenue_centre_id' => $this->hq->id, 'bank' => 'Bank', 'amount' => 120000, 'assessment_id' => $a->id, 'created_by' => $this->accountant->id]);

        // Received with the application letter: the file opens with the officer, the years filled in from the records
        $this->actingAs($this->officer)->post(route('tax-admin.tcc.store'), ['taxpayer_id' => $taxpayer->id, 'revenue_centre_id' => $this->hq->id, 'received_on' => '2026-12-06',
            'purpose' => 'Contract', 'minute' => 'Letter and receipts attached.', 'papers' => [UploadedFile::fake()->create('letter.pdf', 20, 'application/pdf')]])->assertRedirect();
        $app = TccApplication::sole();
        $this->assertSame($this->officer->id, $app->holder_id);
        $this->assertSame([2023, 2024, 2025], $app->years->pluck('year')->all());
        $this->assertEquals(120000, $app->years->last()->tax_paid);
        $this->assertSame('R-9', $app->years->last()->receipts);
        $this->assertSame(1, $app->attachments()->where('category', 'paper')->count());
        $this->assertSame('Letter and receipts attached.', $app->minutes()->sole()->body);
        $this->actingAs($this->officer)->post(route('tax-admin.tcc.store'), ['taxpayer_id' => $taxpayer->id, 'revenue_centre_id' => $this->hq->id, 'received_on' => '2026-12-06'])->assertSessionHasErrors('taxpayer_id');
        $this->actingAs($this->fieldOfficer)->get(route('tax-admin.tcc.show', $app))->assertForbidden();

        // Assessment: not every check ticked, cannot recommend; adjustments need a reason and a year covered
        $years = $app->years->map->only(['year', 'income', 'tax_assessed', 'tax_paid', 'receipts'])->all();
        $this->actingAs($this->officer)->post(route('tax-admin.tcc.review', $app), ['years' => $years, 'checks' => ['identity' => 1]])->assertRedirect();
        $this->post(route('tax-admin.tcc.recommend', $app), ['to_user_id' => $this->dirA->id, 'body' => 'Recommended.'])->assertSessionHasErrors('checks');
        $this->post(route('tax-admin.tcc.adjust', $app), ['year' => 2025, 'field' => 'income', 'amount' => 1000000])->assertSessionHasErrors('reason');
        $this->post(route('tax-admin.tcc.adjust', $app), ['year' => 2020, 'field' => 'income', 'amount' => 1000000, 'reason' => 'x'])->assertSessionHasErrors('year');
        $this->post(route('tax-admin.tcc.adjust', $app), ['year' => 2025, 'field' => 'income', 'amount' => 1000000, 'reason' => 'Rent shown on the bank statement.'])->assertSessionHasNoErrors();
        $this->post(route('tax-admin.tcc.adjust', $app), ['year' => 2025, 'field' => 'tax_assessed', 'amount' => 80000, 'reason' => 'Tax on the rent.'])->assertSessionHasNoErrors();
        $app = $app->fresh(['years', 'adjustments']);
        $this->assertEquals(120000, $app->years->last()->tax_assessed, 'the figures from the records stay');
        $this->assertEquals(200000, $app->adjusted($app->years->last(), 'tax_assessed'));
        $this->assertEquals(80000, $app->outstanding());
        $this->post(route('tax-admin.tcc.adjust', $app), ['year' => 2025, 'field' => 'tax_paid', 'amount' => 80000, 'reason' => 'Paid after the query (receipt R-10).'])->assertSessionHasNoErrors();
        $this->assertEquals(0, $app->fresh(['years', 'adjustments'])->outstanding());
        $this->post(route('tax-admin.tcc.review', $app), ['years' => $years, 'checks' => array_fill_keys(array_keys(TccApplication::CHECKS), 1)])->assertRedirect();

        // Circulation: sent to a colleague for a check, who alone can now work it, and sends it back
        $this->post(route('tax-admin.tcc.send', $app), ['to_user_id' => $colleague->id, 'body' => 'Check the 2025 receipts, please.'])->assertSessionHasNoErrors();
        $this->assertSame($colleague->id, $app->fresh()->holder_id);
        Notification::assertSentTo($colleague, OfficeNotice::class);
        $this->post(route('tax-admin.tcc.adjust', $app), ['year' => 2025, 'field' => 'income', 'amount' => 1, 'reason' => 'x'])->assertForbidden();
        $this->actingAs($colleague)->get(route('tax-admin.tcc.index', ['mine' => 1]))->assertSee($app->number);
        $this->post(route('tax-admin.tcc.send', $app), ['to_user_id' => $this->staffA2->id, 'body' => 'x'])->assertSessionHasErrors('to_user_id');
        $this->post(route('tax-admin.tcc.send', $app), ['to_user_id' => $this->officer->id, 'body' => 'Receipts confirmed on the platform.'])->assertSessionHasNoErrors();

        // Recommended to the Director only; the Director returns it, then approves it
        $this->actingAs($this->officer)->post(route('tax-admin.tcc.recommend', $app), ['to_user_id' => $colleague->id, 'body' => 'x'])->assertSessionHasErrors('to_user_id');
        $this->post(route('tax-admin.tcc.recommend', $app), ['to_user_id' => $this->dirA->id, 'body' => 'Assessed; all paid after adjustment. Recommended.'])->assertSessionHasNoErrors();
        $this->assertSame(TccStatus::Recommended, $app->fresh()->status);
        $this->assertSame($this->dirA->id, $app->fresh()->holder_id);
        Notification::assertSentTo($this->dirA, OfficeNotice::class);
        $this->post(route('tax-admin.tcc.approve', $app))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('tax-admin.tcc.show', $app))->assertOk()->assertSee('Rent shown on the bank statement.')->assertSee('Approve the certificate');
        $this->post(route('tax-admin.tcc.send-back', $app), ['body' => 'Attach the bank statement.'])->assertSessionHasNoErrors();
        $this->assertSame(TccStatus::UnderReview, $app->fresh()->status);
        $this->assertSame($this->officer->id, $app->fresh()->holder_id);
        $this->actingAs($this->officer)->post(route('tax-admin.tcc.papers', $app), ['papers' => [UploadedFile::fake()->create('statement.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->post(route('tax-admin.tcc.recommend', $app), ['to_user_id' => $this->dirA->id, 'body' => 'Statement attached.'])->assertSessionHasNoErrors();
        $this->actingAs($this->dirA)->post(route('tax-admin.tcc.approve', $app), ['body' => 'Approved.'])->assertSessionHasNoErrors();
        $app->refresh();
        $this->assertSame(TccStatus::Approved, $app->status);
        $this->assertSame($this->dirA->id, $app->approved_by);
        $this->assertSame($this->officer->id, $app->holder_id, 'back with the officer to issue it on the platform');

        // The number of the certificate issued on the platform is recorded, with a copy; the file closes
        $this->actingAs($this->officer)->post(route('tax-admin.tcc.record', $app), ['tcc_number' => 'TCC/2026/000123', 'issued_on' => '2026-12-07'])->assertSessionHasErrors('issued_on');
        $this->post(route('tax-admin.tcc.record', $app), ['tcc_number' => 'TCC/2026/000123', 'issued_on' => '2026-12-06', 'copy' => UploadedFile::fake()->create('tcc.pdf', 30, 'application/pdf')])->assertSessionHasNoErrors();
        $app->refresh();
        $this->assertSame(TccStatus::Issued, $app->status);
        $this->assertSame('TCC/2026/000123', $app->tcc_number);
        $this->assertSame('2026-12-31', $app->expires_on->toDateString());
        $this->assertNull($app->holder_id);
        $this->assertTrue($app->isValid());
        $copy = $app->attachments()->where('category', 'tcc_copy')->sole();
        $this->get(route('tax-admin.tcc.attachment', [$app, $copy]))->assertOk();
        $this->assertSame(['received', 'adjusted', 'adjusted', 'adjusted', 'sent', 'sent', 'recommended', 'returned', 'recommended', 'approved', 'recorded'], $app->minutes()->pluck('action')->all());
        $this->assertFalse(Route::has('tax-admin.tcc.certificate'), 'the e-Office no longer prints the certificate');

        // Another taxpayer's file: the Director calls for it and refuses it
        $other = $this->taxpayer(overrides: ['name' => 'Owing Payer']);
        $refused = app(TccService::class)->receive(['taxpayer_id' => $other->id, 'revenue_centre_id' => $this->hq->id, 'received_on' => '2026-12-06'], $this->officer);
        $this->actingAs($this->dirA)->post(route('tax-admin.tcc.refuse', $refused), ['refusal_reason' => 'Assessment unpaid.'])->assertForbidden();
        $this->post(route('tax-admin.tcc.call-for', $refused))->assertSessionHasNoErrors();
        $this->post(route('tax-admin.tcc.refuse', $refused), ['refusal_reason' => 'Assessment unpaid.'])->assertSessionHasNoErrors();
        $this->assertSame(TccStatus::Refused, $refused->fresh()->status);
        $this->assertNull($refused->fresh()->holder_id);
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'TCC refused'));
    }

    public function test_refunds_above_the_threshold_need_the_ec_and_finance_records_payment(): void
    {
        Notification::fake();
        config(['eoffice.refund_ec_threshold' => 1000000]);
        $taxpayer = $this->taxpayer();
        $small = app(RefundService::class)->receive(['taxpayer_id' => $taxpayer->id, 'tax_head_id' => $this->paye->id, 'revenue_centre_id' => $this->hq->id, 'received_on' => '2026-12-05', 'amount_claimed' => 90000, 'grounds' => 'Paid twice.'], $this->officer);
        $this->actingAs($this->officer)->post(route('tax-admin.refunds.recommend', $small), ['amount_approved' => 95000, 'review_note' => 'x'])->assertSessionHasErrors('amount_approved');
        $this->actingAs($this->officer)->post(route('tax-admin.refunds.recommend', $small), ['amount_approved' => 90000, 'review_note' => 'Both receipts seen.'])->assertRedirect();
        $this->actingAs($this->officer)->post(route('tax-admin.refunds.approve', $small))->assertForbidden();
        $this->actingAs($this->dirA)->post(route('tax-admin.refunds.approve', $small))->assertRedirect();
        $this->assertSame(RefundStatus::Approved, $small->fresh()->status);
        Notification::assertSentTo($this->finance, OfficeNotice::class);

        // Finance sees the approved claim and records payment; the officer cannot
        $this->actingAs($this->finance)->get(route('tax-admin.refunds.index'))->assertOk()->assertSee($small->number);
        $this->actingAs($this->officer)->post(route('tax-admin.refunds.pay', $small), ['paid_on' => '2026-12-06', 'payment_reference' => 'PV-1'])->assertForbidden();
        $this->actingAs($this->finance)->post(route('tax-admin.refunds.pay', $small), ['paid_on' => '2026-12-06', 'payment_reference' => 'PV-1'])->assertRedirect();
        $this->assertSame(RefundStatus::Paid, $small->fresh()->status);

        $big = app(RefundService::class)->receive(['taxpayer_id' => $taxpayer->id, 'tax_head_id' => $this->da->id, 'revenue_centre_id' => $this->hq->id, 'received_on' => '2026-12-05', 'amount_claimed' => 2500000, 'grounds' => 'WHT credits.'], $this->officer);
        app(RefundService::class)->recommend($big, 2000000, 'Credits checked.', $this->officer);
        Notification::assertSentTo($this->ec, OfficeNotice::class);
        $this->actingAs($this->dirA)->post(route('tax-admin.refunds.approve', $big))->assertForbidden();
        $this->actingAs($this->finance)->get(route('tax-admin.refunds.show', $big))->assertForbidden();
        $this->actingAs($this->ec)->post(route('tax-admin.refunds.approve', $big))->assertRedirect();
        $this->assertSame(RefundStatus::Approved, $big->fresh()->status);

        $rejected = app(RefundService::class)->receive(['taxpayer_id' => $taxpayer->id, 'tax_head_id' => $this->da->id, 'revenue_centre_id' => $this->hq->id, 'received_on' => '2026-12-05', 'amount_claimed' => 5000, 'grounds' => '?'], $this->officer);
        $this->expectException(ValidationException::class);
        app(RefundService::class)->reject($rejected, 'No overpayment.', $this->dirA);
        app(RefundService::class)->reject($rejected->fresh(), 'Again.', $this->dirA);
    }

    public function test_pages_reports_and_reminders(): void
    {
        Notification::fake();
        $taxpayer = $this->taxpayer();
        $a = $this->issued($taxpayer, 250000);
        $app = app(TccService::class)->receive(['taxpayer_id' => $taxpayer->id, 'revenue_centre_id' => $this->hq->id, 'received_on' => '2026-11-10'], $this->officer);
        app(AssessmentService::class)->receiveObjection($a, ['received_on' => '2026-12-06', 'grounds' => 'Too high.'], $this->officer);
        $refund = app(RefundService::class)->receive(['taxpayer_id' => $taxpayer->id, 'tax_head_id' => $this->da->id, 'revenue_centre_id' => $this->hq->id, 'received_on' => '2026-12-05', 'amount_claimed' => 5000, 'grounds' => 'Overpaid.'], $this->officer);

        foreach ([
            route('tax-admin.taxpayers.index'), route('tax-admin.taxpayers.show', $taxpayer), route('tax-admin.taxpayers.create'), route('tax-admin.taxpayers.edit', $taxpayer),
            route('tax-admin.assessments.index', ['overdue' => 1]), route('tax-admin.assessments.create', ['taxpayer' => $taxpayer->id]), route('tax-admin.assessments.show', $a),
            route('tax-admin.objections.index'), route('tax-admin.objections.show', $a->objections()->first()),
            route('tax-admin.tcc.index'), route('tax-admin.tcc.create'), route('tax-admin.tcc.show', $app),
            route('tax-admin.refunds.index'), route('tax-admin.refunds.create'), route('tax-admin.refunds.show', $refund),
            route('revenue.collections.index'), route('dashboard'),
        ] as $url) {
            $this->actingAs($this->officer)->get($url)->assertOk();
        }
        foreach (['assessments', 'tcc', 'top', 'objections'] as $report) {
            $this->actingAs($this->dirA)->get(route('tax-admin.reports', ['report' => $report, 'from' => '2026-01-01']))->assertOk();
            $this->actingAs($this->dirA)->get(route('tax-admin.reports', ['report' => $report, 'from' => '2026-01-01', 'export' => 'csv']))->assertOk();
        }
        $this->actingAs($this->dirA)->get(route('tax-admin.reports', ['report' => 'assessments', 'export' => 'pdf']))->assertOk();
        $this->actingAs($this->dirA)->get(route('tax-admin.reports', 'tcc'))->assertSee('Overdue');
        $this->actingAs($this->accountant)->get(route('revenue.collections.import'))->assertOk();
        $this->actingAs($this->accountant)->get(route('revenue.bank.import'))->assertOk();
        $this->actingAs($this->accountant)->get(route('revenue.collections.template'))->assertOk();
        $this->actingAs($this->accountant)->get(route('dashboard'))->assertOk()->assertSee('Bank credits not matched');
        $this->actingAs($this->staffA2)->get(route('tax-admin.reports'))->assertForbidden();

        // The TCC received 10 Nov is overdue (14 days): the officer and the manager are reminded
        $this->artisan('taxadmin:reminders')->assertSuccessful();
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'TCC files with you'));
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'TCC applications overdue') && str_contains($n->detail, 'with '.$this->officer->name));
    }
}
