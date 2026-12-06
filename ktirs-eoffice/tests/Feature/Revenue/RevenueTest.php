<?php

namespace Tests\Feature\Revenue;

use App\Enums\Rank;
use App\Enums\ReturnStatus;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\ExecutiveDirectorate;
use App\Models\RevenueCentre;
use App\Models\RevenueReturn;
use App\Models\RevenueTarget;
use App\Models\TaxHead;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Revenue\ReturnService;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RevenueTest extends TestCase
{
    use RefreshDatabase;

    private User $ed;

    private User $director;

    private User $controller;

    private User $officer;

    private User $accountant;

    private RevenueCentre $funtua;

    private RevenueCentre $daura;

    private TaxHead $paye;

    private TaxHead $road;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-06 09:00');
        $this->ed = $this->userOfRank(Rank::ExecutiveDirector);
        $rod = ExecutiveDirectorate::create(['name' => 'Revenue Operations Directorate', 'abbreviation' => 'ROD', 'ed_user_id' => $this->ed->id]);
        $fod = Directorate::factory()->create(['name' => 'Field Operations', 'abbreviation' => 'FOD', 'executive_directorate_id' => $rod->id]);
        $this->director = $this->userOfRank(Rank::Director, ['directorate_id' => $fod->id]);
        $fod->update(['head_user_id' => $this->director->id]);

        $office = Department::create(['directorate_id' => $fod->id, 'name' => 'Funtua Area Revenue Office', 'type' => 'area_office', 'abbreviation' => 'ARO-FUN']);
        $desk = Department::create(['directorate_id' => $fod->id, 'parent_id' => $office->id, 'name' => 'Funtua – Collections', 'type' => 'desk', 'abbreviation' => 'FUN-COL']);
        $this->controller = $this->userOfRank(Rank::HeadOfDepartment, ['directorate_id' => $fod->id, 'department_id' => $office->id]);
        $office->update(['head_user_id' => $this->controller->id]);
        $this->officer = $this->userOfRank(Rank::Staff, ['directorate_id' => $fod->id, 'department_id' => $desk->id]);
        $dauraUnit = Department::create(['directorate_id' => $fod->id, 'name' => 'Daura Area Revenue Office', 'type' => 'area_office', 'abbreviation' => 'ARO-DAU']);

        $rad = Directorate::factory()->create(['name' => 'Revenue Accounting', 'abbreviation' => 'RAD']);
        $this->accountant = $this->userOfRank(Rank::Staff, ['directorate_id' => $rad->id])->assignRole(Roles::REVENUE_ACCOUNTING);

        $this->funtua = RevenueCentre::create(['code' => 'ARO-FUN', 'name' => 'Funtua Area Revenue Office', 'directorate_id' => $fod->id, 'department_id' => $office->id, 'is_active' => true]);
        $this->daura = RevenueCentre::create(['code' => 'ARO-DAU', 'name' => 'Daura Area Revenue Office', 'directorate_id' => $fod->id, 'department_id' => $dauraUnit->id, 'is_active' => true]);
        $this->paye = TaxHead::create(['code' => 'PAYE', 'name' => 'Pay-As-You-Earn (PAYE)', 'category' => 'tax', 'sort_order' => 1, 'is_active' => true]);
        $this->road = TaxHead::create(['code' => 'RT', 'name' => 'Road Taxes', 'category' => 'road', 'sort_order' => 2, 'is_active' => true]);
    }

    public function test_a_return_goes_from_the_office_through_the_director_to_revenue_accounting(): void
    {
        Notification::fake();
        Storage::fake('local');

        // The desk officer opens and fills November's return
        $this->actingAs($this->officer)->post(route('revenue.returns.store'), ['centre' => $this->funtua->id, 'period' => '2026-11'])
            ->assertRedirect();
        $return = RevenueReturn::sole();
        $this->assertSame(['KTIRS/REV/ARO-FUN/2026-11', ReturnStatus::Draft], [$return->reference, $return->status]);
        $this->actingAs($this->officer)->get(route('revenue.returns.edit', $return))->assertOk()->assertSee('Pay-As-You-Earn (PAYE)');

        $this->actingAs($this->officer)->put(route('revenue.returns.update', $return), [
            'lines' => [
                $this->paye->id => ['collected' => '1500000', 'banked' => '1500000', 'receipts' => '42'],
                $this->road->id => ['collected' => '250000.50', 'banked' => '200000', 'note' => 'Balance banked on 2 December'],
            ],
            'remarks' => 'All receipts reconciled.',
            'attachments' => [UploadedFile::fake()->create('bank-statement.pdf', 50, 'application/pdf')],
        ])->assertRedirect(route('revenue.returns.show', $return));
        $return->refresh();
        $this->assertSame(['1750000.50', '1700000.00', 2, 1], [$return->total_collected, $return->total_banked, $return->lines()->count(), $return->attachments()->count()]);

        // Only the Controller submits
        $this->actingAs($this->officer)->post(route('revenue.returns.submit', $return))->assertForbidden();
        $this->actingAs($this->controller)->post(route('revenue.returns.submit', $return))->assertSessionHasNoErrors();
        $this->assertSame(ReturnStatus::Submitted, $return->fresh()->status);
        Notification::assertSentTo($this->director, OfficeNotice::class, fn ($n) => $n->headline === 'Collection return submitted: Funtua Area Revenue Office');

        // Sent: the office can no longer change it; Revenue Accounting cannot accept before the Director verifies
        $this->actingAs($this->officer)->get(route('revenue.returns.edit', $return))->assertForbidden();
        $this->actingAs($this->accountant)->post(route('revenue.returns.accept', $return))->assertForbidden();

        $this->actingAs($this->director)->get(route('revenue.returns.show', $return))->assertOk()->assertSee('Verify');
        $this->actingAs($this->director)->post(route('revenue.returns.verify', $return), ['note' => 'Checked against the bank statement.'])->assertSessionHasNoErrors();
        $this->assertSame(ReturnStatus::Verified, $return->fresh()->status);
        Notification::assertSentTo($this->accountant, OfficeNotice::class, fn ($n) => $n->headline === 'Collection return verified: Funtua Area Revenue Office');

        // Revenue Accounting queries it; the office corrects and resubmits
        $this->actingAs($this->accountant)->post(route('revenue.returns.query', $return), ['note' => ''])->assertSessionHasErrors('note');
        $this->actingAs($this->accountant)->post(route('revenue.returns.query', $return), ['note' => 'Road taxes: bank the balance.']);
        $this->assertSame(ReturnStatus::Queried, $return->fresh()->status);
        Notification::assertSentTo($this->controller, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Road taxes: bank the balance.'));

        $this->actingAs($this->officer)->put(route('revenue.returns.update', $return), [
            'lines' => [$this->paye->id => ['collected' => '1500000', 'banked' => '1500000'], $this->road->id => ['collected' => '250000.50', 'banked' => '250000.50']],
        ]);
        $this->actingAs($this->controller)->post(route('revenue.returns.submit', $return));
        $this->actingAs($this->director)->post(route('revenue.returns.verify', $return));
        $this->actingAs($this->accountant)->post(route('revenue.returns.accept', $return))->assertSessionHasNoErrors();

        $return->refresh();
        $this->assertSame(ReturnStatus::Accepted, $return->status);
        $this->assertSame('1750000.50', $return->total_banked);
        $this->assertSame(['prepared', 'submitted', 'verified', 'queried', 'submitted', 'verified', 'accepted'], $return->steps()->pluck('action')->all());
        $this->assertDatabaseHas('activity_log', ['log_name' => 'revenue', 'event' => 'return_accepted']);

        // The record and its print
        $this->actingAs($this->ed)->get(route('revenue.returns.show', $return))->assertOk()->assertSee('1,750,000.50')->assertSee('bank-statement.pdf');
        $this->actingAs($this->officer)->get(route('revenue.returns.pdf', $return))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->officer)->get(route('revenue.returns.attachment', [$return, $return->attachments()->first()]))->assertOk();

        // Revenue Accounting can reopen an accepted return, with a reason
        $this->actingAs($this->accountant)->post(route('revenue.returns.reopen', $return), ['note' => 'PAYE figure revised by the bank.']);
        $this->assertSame(ReturnStatus::Queried, $return->fresh()->status);
    }

    public function test_when_the_controllers_post_is_vacant_the_director_submits_and_it_goes_straight_to_revenue_accounting(): void
    {
        Notification::fake();
        $return = app(ReturnService::class)->open($this->daura, 2026, 11, $this->director);
        app(ReturnService::class)->save($return, [$this->paye->id => ['collected' => 900000, 'banked' => 900000]], null, $this->director);
        $this->actingAs($this->director)->post(route('revenue.returns.submit', $return))->assertSessionHasNoErrors();

        $this->assertSame(ReturnStatus::Verified, $return->fresh()->status);
        Notification::assertSentTo($this->accountant, OfficeNotice::class);

        // Nobody accepts their own return
        $this->director->givePermissionTo(Roles::MANAGE_REVENUE);
        $this->assertFalse(app(ReturnService::class)->mayAccept($this->director->fresh(), $return->fresh()));
    }

    public function test_a_return_cannot_be_submitted_empty_or_opened_for_a_future_month(): void
    {
        $this->actingAs($this->officer)->post(route('revenue.returns.store'), ['centre' => $this->funtua->id, 'period' => '2027-01'])
            ->assertSessionHasErrors('month');
        $return = app(ReturnService::class)->open($this->funtua, 2026, 12, $this->officer);
        $this->actingAs($this->controller)->post(route('revenue.returns.submit', $return))->assertSessionHasErrors('return');

        // Another office's staff cannot open it
        $this->actingAs($this->officer)->post(route('revenue.returns.store'), ['centre' => $this->daura->id, 'period' => '2026-11'])->assertForbidden();
    }

    public function test_who_sees_which_offices(): void
    {
        $return = app(ReturnService::class)->open($this->daura, 2026, 11, $this->director);
        $outsider = $this->userOfRank(Rank::Staff);
        $auditor = $this->userOfRank(Rank::Staff)->assignRole(Roles::AUDITOR);

        $this->actingAs($outsider)->get(route('revenue.index'))->assertForbidden();
        $this->actingAs($outsider)->get(route('dashboard'))->assertOk()->assertDontSee('Monthly returns');

        // The Funtua officer sees only Funtua; the ED, the Director, the auditor and Revenue Accounting see both
        $this->actingAs($this->officer)->get(route('revenue.index', ['period' => '2026-11']))->assertOk()
            ->assertSee('Funtua Area Revenue Office')->assertDontSee('Daura Area Revenue Office');
        $this->actingAs($this->officer)->get(route('revenue.returns.show', $return))->assertForbidden();
        foreach ([$this->ed, $this->director, $auditor, $this->accountant] as $user) {
            $this->actingAs($user)->get(route('revenue.index', ['period' => '2026-11']))->assertOk()->assertSee('Daura Area Revenue Office');
            $this->actingAs($user)->get(route('revenue.returns.show', $return))->assertOk();
        }
        // Viewing is not editing
        $this->actingAs($auditor)->put(route('revenue.targets.update'), ['centre' => $this->funtua->id, 'year' => 2026, 'amounts' => []])->assertForbidden();
        $this->actingAs($auditor)->get(route('revenue.setup'))->assertForbidden();
    }

    public function test_late_returns_are_flagged_and_the_office_is_reminded(): void
    {
        Notification::fake();
        app(ReturnService::class)->open($this->daura, 2026, 11, $this->director); // a draft is not "sent"

        // Before the due date (10 December): nothing is late
        $this->assertSame(0, app(ReturnService::class)->remindLate());
        $this->actingAs($this->accountant)->get(route('revenue.index', ['period' => '2026-11']))->assertOk()->assertDontSee('Late');

        $this->travelTo('2026-12-14 08:00');
        $this->artisan('revenue:late-reminders')->expectsOutput('Reminded 2 office(s) of an overdue collection return.')->assertSuccessful();
        Notification::assertSentTo($this->controller, OfficeNotice::class, fn ($n) => $n->headline === 'Collection return overdue: Funtua Area Revenue Office');
        Notification::assertSentTo($this->director, OfficeNotice::class, fn ($n) => $n->headline === 'Collection return overdue: Daura Area Revenue Office');

        $this->actingAs($this->accountant)->get(route('revenue.reports', ['report' => 'status', 'year' => 2026, 'to' => 11]))->assertOk()
            ->assertSee('Late and not yet sent')->assertSee('4 days')->assertSee('Not started');
    }

    public function test_targets_are_set_on_screen_and_imported_from_csv(): void
    {
        $this->actingAs($this->accountant)->put(route('revenue.targets.update'), [
            'centre' => $this->funtua->id, 'year' => 2026,
            'amounts' => [$this->paye->id => [1 => '100000', 2 => '120000', 3 => '']],
        ])->assertRedirect();
        $this->assertSame(2, RevenueTarget::count());
        $this->actingAs($this->officer)->get(route('revenue.targets.index', ['centre' => $this->funtua->id, 'year' => 2026]))->assertOk()
            ->assertSee('120,000')->assertDontSee('Save targets');
        $this->actingAs($this->officer)->put(route('revenue.targets.update'), ['centre' => $this->funtua->id, 'year' => 2026])->assertForbidden();

        // Problems anywhere: nothing imported, every problem listed
        $bad = "office_code,tax_head_code,year,month,amount\nARO-XXX,PAYE,2026,1,5\nARO-FUN,VAT,2026,13,abc\n";
        $this->actingAs($this->accountant)->post(route('revenue.targets.import.store'), ['file' => UploadedFile::fake()->createWithContent('t.csv', $bad)])
            ->assertOk()->assertSee('is not a revenue office')->assertSee('is not a tax head')->assertSee('month must be 1 to 12')->assertSee('amount must be a number');
        $this->assertSame(2, RevenueTarget::count());

        // An annual amount is spread over the year to the kobo; a monthly one replaces that month
        $good = "office_code,tax_head_code,year,month,amount\naro-dau,RT,2026,all,\"1,000,000\"\nARO-FUN,PAYE,2026,2,0\nARO-FUN,RT,2026,,\n";
        $this->actingAs($this->accountant)->post(route('revenue.targets.import.store'), ['file' => UploadedFile::fake()->createWithContent('t.csv', $good)])
            ->assertRedirect(route('revenue.targets.index'))->assertSessionHas('status', '2 target row(s) imported.');
        $daura = RevenueTarget::where('revenue_centre_id', $this->daura->id)->where('tax_head_id', $this->road->id);
        $this->assertSame(12, $daura->count());
        $this->assertEquals(1000000, (float) $daura->sum('amount'));
        $this->assertSame('83333.37', RevenueTarget::where('revenue_centre_id', $this->daura->id)->where('month', 12)->value('amount'));
        $this->assertNull(RevenueTarget::where('revenue_centre_id', $this->funtua->id)->where('month', 2)->first(), '0 removes a target');

        $csv = $this->actingAs($this->accountant)->get(route('revenue.targets.template', ['year' => 2026]))->streamedContent();
        $this->assertStringContainsString('ARO-DAU,RT,2026,all,1000000.00', $csv);
        $this->assertStringContainsString('ARO-FUN,PAYE,2026,all,100000.00', $csv);
        $this->actingAs($this->officer)->get(route('revenue.targets.import'))->assertForbidden();
    }

    public function test_reports_show_performance_against_target(): void
    {
        foreach ([$this->funtua, $this->daura] as $centre) {
            foreach ([10, 11] as $m) {
                RevenueTarget::create(['revenue_centre_id' => $centre->id, 'tax_head_id' => $this->paye->id, 'year' => 2026, 'month' => $m, 'amount' => 1000000]);
            }
        }
        $service = app(ReturnService::class);
        $make = function (RevenueCentre $centre, int $month, float $amount, User $by) use ($service) {
            $r = $service->open($centre, 2026, $month, $by);
            $service->save($r, [$this->paye->id => ['collected' => $amount, 'banked' => $amount]], null, $by);

            return $r->fresh('centre');
        };
        // Funtua: both months accepted, 1.8m of 2m. Daura: October accepted at 1.2m; November only submitted.
        foreach ([[10, 800000], [11, 1000000]] as [$m, $a]) {
            $r = $make($this->funtua, $m, $a, $this->officer);
            $service->submit($r, $this->controller);
            $service->verify($r->fresh(), $this->director, null);
            $service->accept($r->fresh(), $this->accountant, null);
        }
        $r = $make($this->daura, 10, 1200000, $this->director);
        $service->submit($r, $this->director);
        $service->accept($r->fresh(), $this->accountant, null);
        $service->submit($make($this->daura, 11, 500000, $this->director), $this->director);

        $this->actingAs($this->accountant)->get(route('revenue.reports', ['report' => 'performance', 'year' => 2026, 'from' => 10, 'to' => 11]))->assertOk()
            ->assertSeeInOrder(['Funtua Area Revenue Office', '2,000,000.00', '1,800,000.00', '90.0%', 'Daura Area Revenue Office', '1,200,000.00', '60.0%'])
            ->assertSee('Collections count only returns accepted');
        $this->actingAs($this->accountant)->get(route('revenue.reports', ['report' => 'performance', 'year' => 2026, 'from' => 10, 'to' => 11, 'basis' => 'received']))->assertOk()
            ->assertSeeInOrder(['Funtua Area Revenue Office', '90.0%', 'Daura Area Revenue Office', '85.0%']);

        $this->actingAs($this->accountant)->get(route('revenue.reports', ['report' => 'heads', 'year' => 2026, 'from' => 10, 'to' => 11]))->assertOk()
            ->assertSee('Pay-As-You-Earn (PAYE)')->assertSee('3,000,000.00')->assertSee('75.0%');
        $this->actingAs($this->accountant)->get(route('revenue.reports', ['report' => 'trend', 'year' => 2026, 'centre' => $this->funtua->id]))->assertOk()
            ->assertSee('November')->assertSee('1,800,000.00');

        // The officer's reports cover Funtua only
        $this->actingAs($this->officer)->get(route('revenue.reports', ['year' => 2026, 'from' => 10, 'to' => 11]))->assertOk()
            ->assertSee('Funtua Area Revenue Office')->assertDontSee('Daura Area Revenue Office');

        $csv = $this->actingAs($this->accountant)->get(route('revenue.reports', ['report' => 'performance', 'year' => 2026, 'from' => 10, 'to' => 11, 'export' => 'csv']))->streamedContent();
        $this->assertStringContainsString('1,"Funtua Area Revenue Office","2,000,000.00","1,800,000.00",90.0%', $csv);
        $this->assertStringContainsString('2,"Daura Area Revenue Office","2,000,000.00","1,200,000.00",60.0%', $csv);
        $this->actingAs($this->accountant)->get(route('revenue.reports', ['report' => 'status', 'export' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertDatabaseHas('activity_log', ['log_name' => 'revenue', 'event' => 'export']);

        // Dashboards
        $this->actingAs($this->accountant)->get(route('dashboard'))->assertOk()->assertSee('Returns for November 2026 received')->assertSee('75.0%')->assertSee('₦3,000,000 of ₦4,000,000', false);
        $this->actingAs($this->controller)->get(route('dashboard'))->assertOk()->assertSee('of 1');
    }

    public function test_revenue_accounting_keeps_the_tax_heads_and_offices(): void
    {
        $this->actingAs($this->accountant)->get(route('revenue.setup'))->assertOk()->assertSee('ARO-FUN');
        $this->actingAs($this->accountant)->post(route('revenue.setup.heads.store'), ['code' => 'lst', 'name' => 'Land Use Charge', 'category' => 'non_tax', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(TaxHead::where('code', 'LST')->sole()->is_active);
        $this->actingAs($this->accountant)->put(route('revenue.setup.heads.update', $this->road), ['code' => 'RT', 'name' => 'Road Taxes', 'category' => 'road'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($this->road->fresh()->is_active, 'unticked: no longer in use');

        $this->actingAs($this->accountant)->post(route('revenue.setup.centres.store'), ['code' => 'ARO-FUN2', 'name' => 'Again', 'department_id' => $this->funtua->department_id])
            ->assertSessionHasErrors('department_id');
        $pitd = Directorate::factory()->create(['abbreviation' => 'PITD']);
        $this->actingAs($this->accountant)->post(route('revenue.setup.centres.store'), ['code' => 'pitd', 'name' => 'Personal Income Tax (HQ)', 'directorate_id' => $pitd->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($pitd->id, RevenueCentre::where('code', 'PITD')->sole()->directorate_id);

        $this->actingAs($this->officer)->post(route('revenue.setup.heads.store'), ['code' => 'X', 'name' => 'X', 'category' => 'tax'])->assertForbidden();
    }
}
