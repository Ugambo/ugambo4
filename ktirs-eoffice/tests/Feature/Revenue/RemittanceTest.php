<?php

namespace Tests\Feature\Revenue;

use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\RemittanceSchedule;
use App\Models\RevenueCentre;
use App\Models\RevenueReturn;
use App\Models\Setting;
use App\Models\StateRemittance;
use App\Models\TaxHead;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Revenue Accounting records payments into the State account; the month's schedule compares them with the
 * accepted returns, the Director certifies it, it goes to the Accountant-General and is acknowledged.
 */
class RemittanceTest extends TestCase
{
    use RefreshDatabase;

    private User $ec;

    private User $ed;

    private User $director;

    private User $accountant;

    private User $staff;

    private TaxHead $paye;

    private TaxHead $road;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-12-14 09:00'); // a Monday, after the 10th
        $this->ec = $this->userOfRank(Rank::ExecutiveChairman);
        $this->ed = $this->userOfRank(Rank::ExecutiveDirector);
        $rad = Directorate::factory()->create(['name' => 'Revenue Accounting', 'abbreviation' => 'RAD', 'supervising_ed_id' => $this->ed->id]);
        $this->director = $this->userOfRank(Rank::Director, ['directorate_id' => $rad->id, 'name' => 'Director RAD']);
        $rad->update(['head_user_id' => $this->director->id]);
        $this->accountant = $this->userOfRank(Rank::Staff, ['directorate_id' => $rad->id, 'name' => 'Accountant'])->assignRole(Roles::REVENUE_ACCOUNTING);
        $this->staff = $this->userOfRank(Rank::Staff);

        $fod = Directorate::factory()->create(['name' => 'Field Operations', 'abbreviation' => 'FOD']);
        $centre = RevenueCentre::create(['code' => 'ARO-FUN', 'name' => 'Funtua Area Revenue Office', 'directorate_id' => $fod->id, 'is_active' => true]);
        $this->paye = TaxHead::create(['code' => 'PAYE', 'name' => 'Pay-As-You-Earn (PAYE)', 'category' => 'tax', 'sort_order' => 1, 'is_active' => true]);
        $this->road = TaxHead::create(['code' => 'RT', 'name' => 'Road Taxes', 'category' => 'road', 'sort_order' => 2, 'is_active' => true]);

        // November's accepted return: ₦5,000,000 PAYE and ₦1,200,000 road taxes; a draft one is not counted
        $return = RevenueReturn::create(['reference' => 'R/1', 'revenue_centre_id' => $centre->id, 'year' => 2026, 'month' => 11, 'status' => 'accepted', 'total_collected' => 6200000, 'total_banked' => 6200000]);
        $return->lines()->create(['tax_head_id' => $this->paye->id, 'collected' => 5000000, 'banked' => 5000000]);
        $return->lines()->create(['tax_head_id' => $this->road->id, 'collected' => 1200000, 'banked' => 1200000]);
        $other = RevenueCentre::create(['code' => 'ARO-DAU', 'name' => 'Daura Area Revenue Office', 'directorate_id' => $fod->id, 'is_active' => true]);
        $draft = RevenueReturn::create(['reference' => 'R/2', 'revenue_centre_id' => $other->id, 'year' => 2026, 'month' => 11, 'status' => 'draft', 'total_collected' => 900000]);
        $draft->lines()->create(['tax_head_id' => $this->paye->id, 'collected' => 900000, 'banked' => 0]);
    }

    private function pay(array $data, ?User $by = null)
    {
        return $this->actingAs($by ?? $this->accountant)->post(route('revenue.remittances.store'), $data + [
            'month' => '2026-11', 'paid_on' => '2026-12-03', 'bank' => 'Sample Bank', 'account' => 'Consolidated Revenue Fund', 'transaction_reference' => 'TRF-001', 'amount' => '5000000',
            'tax_head_id' => $this->paye->id,
        ]);
    }

    public function test_payments_are_recorded_and_the_schedule_is_certified_sent_and_acknowledged(): void
    {
        $this->actingAs($this->staff)->get(route('revenue.remittances.index'))->assertForbidden();
        $this->pay([], $this->staff)->assertForbidden();

        // Payments for November: by head, or for all heads; no future dates or repeats of a bank reference
        $this->pay(['paid_on' => '2026-12-20'])->assertSessionHasErrors('paid_on');
        $this->pay([])->assertSessionHasNoErrors()->assertRedirect(route('revenue.remittances.index', ['month' => '2026-11']));
        $this->pay(['amount' => '10'])->assertSessionHasErrors('transaction_reference');
        $this->pay(['transaction_reference' => 'TRF-002', 'amount' => '1000000', 'tax_head_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame(2, StateRemittance::count());
        $this->assertStringContainsString('/RAD/SAP/', StateRemittance::first()->reference);

        $page = $this->actingAs($this->accountant)->get(route('revenue.remittances.index', ['month' => '2026-11']))->assertOk()
            ->assertSee('₦6,200,000.00')->assertSee('₦6,000,000.00')->assertSee('₦200,000.00')->assertSee('Paid in for all revenue heads')->assertSee('Prepare the schedule');
        $page->assertSee('1 of 2 office returns accepted');

        // Prepared by the accountant; the Director is told and certifies; the month closes
        $this->actingAs($this->accountant)->post(route('revenue.remittances.prepare'), ['month' => '2026-12'])->assertSessionHasErrors('month');
        $this->actingAs($this->accountant)->post(route('revenue.remittances.prepare'), ['month' => '2026-11', 'remarks' => 'Road taxes balance paid in December.'])
            ->assertSessionHasNoErrors();
        $schedule = RemittanceSchedule::sole();
        $this->assertSame('draft', $schedule->status);
        $this->assertSame('6200000.00', $schedule->collected);
        Notification::assertSentTo($this->director, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Remittance schedule to certify'));
        $this->actingAs($this->accountant)->post(route('revenue.remittances.certify', $schedule))->assertForbidden();
        $this->actingAs($this->accountant)->get(route('revenue.remittances.pdf', $schedule))->assertNotFound();

        // A late payment before certifying is taken into the certified figures
        $this->pay(['transaction_reference' => 'TRF-003', 'amount' => '200000', 'tax_head_id' => $this->road->id, 'paid_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->actingAs($this->director)->get(route('revenue.remittances.index', ['month' => '2026-11']))->assertOk()->assertSee('Certify the schedule');
        $this->actingAs($this->director)->post(route('revenue.remittances.certify', $schedule))->assertSessionHasNoErrors();
        $schedule->refresh();
        $this->assertSame('certified', $schedule->status);
        $this->assertSame('6200000.00', $schedule->remitted);
        Notification::assertSentTo($this->accountant, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Remittance schedule certified'));
        $this->pay(['transaction_reference' => 'TRF-004', 'amount' => '1'])->assertSessionHasErrors('amount');
        $this->actingAs($this->accountant)->delete(route('revenue.remittances.destroy', StateRemittance::first()))->assertSessionHasErrors('remittance');

        // The Director may open it again before it is sent
        $this->actingAs($this->director)->post(route('revenue.remittances.reopen', $schedule), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->director)->post(route('revenue.remittances.reopen', $schedule), ['reason' => 'Wrong bank on one line.'])->assertSessionHasNoErrors();
        $this->assertSame('draft', $schedule->fresh()->status);
        $this->actingAs($this->director)->post(route('revenue.remittances.certify', $schedule))->assertSessionHasNoErrors();

        // The PDF on the letterhead to the Accountant-General
        Setting::put('remittance_addressee', "The Accountant-General\nKatsina");
        $this->actingAs($this->ed)->get(route('revenue.remittances.pdf', $schedule))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Sent, then acknowledged; dates are checked
        $this->actingAs($this->accountant)->post(route('revenue.remittances.acknowledged', $schedule), ['acknowledged_on' => '2026-12-14'])->assertSessionHasErrors('acknowledged_on');
        $this->actingAs($this->accountant)->post(route('revenue.remittances.sent', $schedule), ['sent_on' => '2026-12-20'])->assertSessionHasErrors('sent_on');
        $this->actingAs($this->accountant)->post(route('revenue.remittances.sent', $schedule), ['sent_on' => '2026-12-14'])->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post(route('revenue.remittances.reopen', $schedule), ['reason' => 'Too late'])->assertSessionHasErrors('status');
        $this->actingAs($this->accountant)->post(route('revenue.remittances.acknowledged', $schedule), ['acknowledged_on' => '2026-12-14', 'acknowledgment_reference' => 'AG/REV/118'])
            ->assertSessionHasNoErrors();
        $this->assertSame('acknowledged', $schedule->fresh()->status);
        $this->actingAs($this->accountant)->get(route('revenue.remittances.index', ['month' => '2026-11']))->assertSee('Acknowledged 14 Dec 2026 (ref. AG/REV/118)');
    }

    public function test_reminders_report_dashboard_and_settings(): void
    {
        // Past the 10th, nothing paid in: Revenue Accounting is reminded (on the day after the due day, then Mondays)
        $this->artisan('revenue:remittance-reminders')->assertSuccessful();
        Notification::assertSentTo($this->accountant, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Remittance overdue: November 2026')
            && str_contains($n->detail, '₦6,200,000.00 collected is not yet paid'));
        Notification::assertSentTo($this->director, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Remittance overdue'));
        Notification::assertNotSentTo($this->ec, OfficeNotice::class);

        $this->travelTo('2026-12-15 09:00'); // a Tuesday: not reminded again
        Notification::fake();
        $this->artisan('revenue:remittance-reminders')->assertSuccessful();
        Notification::assertNothingSent();

        // A later due day moves the reminder
        Setting::put('remittance_due_day', 20);
        $this->travelTo('2026-12-21 09:00');
        $this->artisan('revenue:remittance-reminders')->assertSuccessful();
        Notification::assertSentTo($this->accountant, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Due by 20 December 2026'));

        // The report and the dashboard
        $this->pay([])->assertSessionHasNoErrors();
        $this->actingAs($this->accountant)->get(route('revenue.reports', ['report' => 'remittances', 'year' => 2026, 'from' => 11, 'to' => 11]))->assertOk()
            ->assertSee('Payments into the State account')->assertSee('6,200,000.00')->assertSee('5,000,000.00')->assertSee('Not prepared');
        $this->actingAs($this->accountant)->get(route('dashboard'))->assertOk()->assertSee('State account')->assertSee('₦1,200,000.00');
        $this->actingAs($this->staff)->get(route('dashboard'))->assertOk()->assertDontSee('State account');
        $this->actingAs($this->ec)->get(route('revenue.remittances.index', ['month' => '2026-11']))->assertOk()->assertDontSee('Record a payment');
    }
}
