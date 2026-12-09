<?php

namespace Tests\Feature\Travel;

use App\Enums\Rank;
use App\Enums\TravelStatus;
use App\Models\DiaryEntry;
use App\Models\Directorate;
use App\Models\Setting;
use App\Models\TravelDayBand;
use App\Models\TravelRate;
use App\Models\TravelReason;
use App\Models\TravelRequest;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Database\Seeders\TravelRateSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Staff ask to travel; the head of unit recommends; the ED (or the EC, for EDs, trips abroad and large
 * estimates) approves; Finance & Accounts pays the advance; the traveller reports and retires it with
 * receipts; Finance accepts it or returns it.
 */
class TravelTest extends DocumentTestCase
{
    private User $accounts;

    private User $ags;

    private User $agsClerk;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-08 09:00')); // a Tuesday
        $this->seed(TravelRateSeeder::class);
        $agsd = Directorate::factory()->create(['name' => 'Administration & General Services', 'abbreviation' => 'AGSD', 'supervising_ed_id' => $this->ed->id]);
        $this->ags = $this->userOfRank(Rank::HeadOfDepartment, ['name' => 'AGS Head of Unit', 'directorate_id' => $agsd->id]);
        $this->agsClerk = $this->userOfRank(Rank::Staff, ['name' => 'AGS Clerk', 'directorate_id' => $agsd->id]);
        $this->accounts = $this->userOfRank(Rank::Staff, ['name' => 'Accounts Officer', 'directorate_id' => $this->b->id])->assignRole(Roles::ACCOUNTS);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function told(User $user, string $headline): void
    {
        Notification::assertSentTo($user, OfficeNotice::class, fn (OfficeNotice $n) => str_contains($n->headline, $headline));
    }

    private function reason(string $name): int
    {
        return TravelReason::where('name', $name)->value('id');
    }

    private function ask(User $by, array $data = []): TravelRequest
    {
        $this->actingAs($by)->post(route('travel.store'), $data + [
            'purpose' => 'Joint Tax Board workshop on PAYE', 'destination' => 'Kaduna', 'scope' => 'outside_state',
            'departs_on' => '2026-12-14', 'returns_on' => '2026-12-17', 'mode' => 'road', 'fare' => 12000, 'other_costs' => 3000,
            'travel_reason_id' => $this->reason('Meeting or official assignment'), 'distance_km' => 520,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return TravelRequest::latest('id')->first();
    }

    public function test_staff_ask_the_head_recommends_the_ed_approves_and_accounts_pay_the_advance(): void
    {
        Notification::fake();
        $this->actingAs($this->staffA)->get(route('travel.create'))->assertOk()->assertSee('HOD A to recommend', false);
        $t = $this->ask($this->staffA);

        // GL 8 by rank (no staff record): 3 nights at the sample senior staff rate elsewhere in Nigeria
        $this->assertSame(8, $t->grade_level);
        $this->assertSame(3, $t->nights);
        $this->assertEquals(75000, (float) $t->allowance);
        $this->assertEquals(90000, (float) $t->estimate);
        $this->assertEquals(90000, (float) $t->advance_requested);
        $this->assertSame(TravelStatus::Recommendation, $t->status);
        $this->assertSame($this->hodA->id, $t->recommender_id);
        $this->assertSame($this->ed->id, $t->approver_id);
        $this->assertStringStartsWith('KTIRS/FAD/TRV/2026/', $t->number);
        $this->told($this->hodA, 'To recommend');

        // Only the head recommends; others in the directorate cannot see it
        $this->actingAs($this->staffB)->get(route('travel.show', $t))->assertForbidden();
        $this->actingAs($this->ed)->post(route('travel.approve', $t))->assertForbidden();
        $this->actingAs($this->hodA)->post(route('travel.recommend', $t), ['note' => 'Needed for the PAYE review.'])->assertRedirect();
        $this->assertSame(TravelStatus::Approval, $t->fresh()->status);
        $this->told($this->ed, 'To approve');

        // The traveller cannot pay their own advance; the ED approves; Accounts are told
        $this->actingAs($this->ed)->post(route('travel.approve', $t))->assertRedirect();
        $t->refresh();
        $this->assertSame(TravelStatus::Approved, $t->status);
        $this->assertTrue($t->waitingForAdvance());
        $this->told($this->staffA, 'Travel approved');
        $this->told($this->accounts, 'Advance to pay');
        $this->actingAs($this->staffA)->post(route('travel.advance', $t), ['amount' => 90000, 'paid_on' => '2026-12-08', 'reference' => 'PV/1'])->assertForbidden();

        $this->actingAs($this->accounts)->post(route('travel.advance', $t), ['amount' => 95000, 'paid_on' => '2026-12-08', 'reference' => 'PV/1'])->assertSessionHasErrors('amount');
        $this->actingAs($this->accounts)->post(route('travel.advance', $t), ['amount' => 90000, 'paid_on' => '2026-12-08', 'reference' => 'PV/FAD/2026/0001'])->assertRedirect();
        $t->refresh();
        $this->assertSame(TravelStatus::Advanced, $t->status);
        $this->told($this->staffA, 'Advance paid');

        // Not before the trip: no retirement, and no cancelling once the advance is paid
        $this->actingAs($this->staffA)->post(route('travel.retire', $t), ['report' => 'x', 'returned_on' => '2026-12-08'])->assertForbidden();
        $this->actingAs($this->staffA)->post(route('travel.cancel', $t), ['reason' => 'x'])->assertForbidden();

        $this->actingAs($this->staffA)->get(route('travel.show', $t))->assertOk()->assertSee('₦90,000.00')->assertSee('Advance paid');
        $this->actingAs($this->staffA)->get(route('travel.approval', $t))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->dirA)->get(route('travel.show', $t))->assertOk(); // the Director of the directorate reads it
    }

    public function test_the_traveller_retires_with_receipts_and_accounts_query_then_accept_the_refund(): void
    {
        Notification::fake();
        $t = $this->ask($this->staffA);
        $this->actingAs($this->hodA)->post(route('travel.recommend', $t));
        $this->actingAs($this->ed)->post(route('travel.approve', $t));
        $this->actingAs($this->accounts)->post(route('travel.advance', $t), ['amount' => 90000, 'paid_on' => '2026-12-08', 'reference' => 'PV/1']);

        // Back a night early, with a cheaper fare: 2 nights, ₦50,000 + ₦10,000 + ₦3,000 = ₦63,000; ₦27,000 to refund
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:00'));
        $this->actingAs($this->staffA)->post(route('travel.retire', $t), [
            'report' => 'Attended the workshop. Notes filed.', 'returned_on' => '2026-12-16', 'actual_fare' => 10000, 'actual_other' => 3000,
            'attachments' => [UploadedFile::fake()->create('ticket.pdf', 20, 'application/pdf')],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $t->refresh();
        $this->assertSame(TravelStatus::Retiring, $t->status);
        $this->assertSame(2, $t->actual_nights);
        $this->assertEquals(63000, (float) $t->actual_total);
        $this->assertEquals(27000, (float) $t->balance);
        $this->assertSame(1, $t->attachments()->where('category', 'receipt')->count());
        $this->told($this->accounts, 'Retirement to check');

        // Returned for correction, sent again, accepted with the refund receipt
        $this->actingAs($this->accounts)->post(route('travel.query', $t), ['reason' => 'Attach the hotel bill.'])->assertRedirect();
        $this->assertSame(TravelStatus::Advanced, $t->fresh()->status);
        $this->told($this->staffA, 'Retirement returned');
        $this->actingAs($this->staffA)->post(route('travel.retire', $t), [
            'report' => 'Attended the workshop. Notes filed.', 'returned_on' => '2026-12-16', 'actual_fare' => 10000, 'actual_other' => 3000,
            'attachments' => [UploadedFile::fake()->create('hotel.pdf', 20, 'application/pdf')],
        ])->assertRedirect();
        $this->actingAs($this->accounts)->post(route('travel.settle', $t), [])->assertSessionHasErrors('settled_reference');
        $this->actingAs($this->accounts)->post(route('travel.settle', $t), ['settled_reference' => 'RCT/2026/88', 'settled_on' => '2026-12-18'])->assertRedirect();
        $t->refresh();
        $this->assertSame(TravelStatus::Retired, $t->status);
        $this->assertSame('Retired: refunded', $t->stateLabel());
        $this->told($this->staffA, 'Retired');

        $this->actingAs($this->staffA)->get(route('travel.statement', $t))->assertOk()->assertHeader('content-type', 'application/pdf');
        $receipt = $t->attachments()->first();
        $this->actingAs($this->staffA)->get(route('travel.attachment', [$t, $receipt]))->assertOk();
        $this->actingAs($this->staffB)->get(route('travel.attachment', [$t, $receipt]))->assertForbidden();
    }

    public function test_eds_and_trips_abroad_go_to_the_ec_and_an_eds_approved_travel_goes_into_their_diary(): void
    {
        Notification::fake();
        $pa = $this->userOfRank(Rank::Staff, ['name' => 'PA to ED', 'pa_to_id' => $this->ed->id]);

        // The P.A. asks for the ED; the EC approves; the ED's diary shows the time away
        $t = $this->ask($pa, ['traveller_id' => $this->ed->id, 'destination' => 'Abuja', 'mode' => 'air', 'fare' => 185000]);
        $this->assertSame($this->ed->id, $t->traveller_id);
        $this->assertSame($pa->id, $t->created_by);
        $this->assertSame(TravelStatus::Approval, $t->status);
        $this->assertSame($this->ec->id, $t->approver_id);
        $this->actingAs($this->ec)->post(route('travel.approve', $t))->assertRedirect();
        $entry = DiaryEntry::find($t->fresh()->diary_entry_id);
        $this->assertNotNull($entry);
        $this->assertSame($this->ed->id, $entry->office_id);
        $this->assertSame('away', $entry->kind);
        $this->assertSame('Mon 14 Dec – Thu 17 Dec 2026', $entry->timeRange());

        // Someone else cannot ask for the ED
        $this->actingAs($this->staffA)->post(route('travel.store'), ['traveller_id' => $this->ed->id, 'purpose' => 'x', 'destination' => 'Abuja',
            'scope' => 'outside_state', 'departs_on' => '2026-12-21', 'returns_on' => '2026-12-22', 'mode' => 'road',
            'travel_reason_id' => $this->reason('Court appearance'), 'distance_km' => 1000])->assertForbidden();

        // A Director abroad goes to the EC; so does a large estimate within the country
        $abroad = $this->ask($this->dirA, ['scope' => 'abroad', 'destination' => 'Accra', 'departs_on' => '2026-12-21', 'returns_on' => '2026-12-23']);
        $this->assertNull($abroad->recommender_id);
        $this->assertSame($this->ec->id, $abroad->approver_id);
        $large = $this->ask($this->dirB, ['fare' => 990000]);
        $this->assertSame($this->ec->id, $large->approver_id);
        $this->assertSame($this->ed->id, $this->ask($this->staffB, ['departs_on' => '2026-12-21', 'returns_on' => '2026-12-21'])->approver_id);

        // Overlapping trips for the same person are refused
        $this->actingAs($this->dirA)->post(route('travel.store'), ['purpose' => 'x', 'destination' => 'Kano', 'scope' => 'outside_state',
            'departs_on' => '2026-12-22', 'returns_on' => '2026-12-22', 'mode' => 'road', 'travel_reason_id' => $this->reason('Court appearance'),
            'distance_km' => 340])->assertSessionHasErrors('departs_on');

        // The EC's own travel needs no approval; cancelling takes it out of the diary
        $own = $this->ask($this->ec, ['advance_requested' => 0]);
        $this->assertSame(TravelStatus::Approved, $own->status);
        $this->actingAs($this->ec)->post(route('travel.cancel', $own), ['reason' => 'Meeting postponed.'])->assertRedirect();
        $this->assertSame(TravelStatus::Cancelled, $own->fresh()->status);
        $this->assertTrue($own->fresh()->diaryEntry->isCancelled());
    }

    public function test_day_trips_get_a_share_of_the_night_rate_by_kilometres_and_reason(): void
    {
        Notification::fake();
        $field = $this->reason('Field work, monitoring or enforcement');

        // GL 8 within the State: ₦12,000 a night. 320 km there and back is 75%; field work carries all of it: ₦9,000
        $t = $this->ask($this->staffA, ['scope' => 'within_state', 'destination' => 'Funtua', 'departs_on' => '2026-12-10', 'returns_on' => '2026-12-10',
            'travel_reason_id' => $field, 'distance_km' => 320, 'fare' => 0, 'other_costs' => 0, 'advance_requested' => 0]);
        $this->assertSame(0, $t->nights);
        $this->assertEquals(75, (float) $t->day_share);
        $this->assertEquals(9000, (float) $t->allowance);
        $this->actingAs($this->staffA)->get(route('travel.show', $t))->assertOk()->assertSee('Day trip, 320 km: 75% of ₦12,000.00')
            ->assertSee('Field work, monitoring or enforcement');

        // Training carries half: 75% × 50% = 37.5%, ₦4,500. Under 50 km carries nothing.
        $training = $this->ask($this->staffA, ['scope' => 'within_state', 'departs_on' => '2026-12-11', 'returns_on' => '2026-12-11',
            'travel_reason_id' => $this->reason('Training or workshop'), 'distance_km' => 320]);
        $this->assertEquals(37.5, (float) $training->day_share);
        $this->assertEquals(4500, (float) $training->allowance);
        $near = $this->ask($this->staffA, ['scope' => 'within_state', 'departs_on' => '2026-12-21', 'returns_on' => '2026-12-21', 'travel_reason_id' => $field, 'distance_km' => 30]);
        $this->assertEquals(0, (float) $near->allowance);

        // The kilometres are needed within Nigeria, not abroad; the reason always
        $base = ['purpose' => 'x', 'destination' => 'Kano', 'scope' => 'outside_state', 'departs_on' => '2026-12-28', 'returns_on' => '2026-12-28', 'mode' => 'road'];
        $this->actingAs($this->staffA)->post(route('travel.store'), $base + ['travel_reason_id' => $field])->assertSessionHasErrors('distance_km');
        $this->actingAs($this->staffA)->post(route('travel.store'), $base + ['distance_km' => 340])->assertSessionHasErrors('travel_reason_id');
        $abroad = $this->ask($this->dirA, ['scope' => 'abroad', 'destination' => 'Maradi', 'departs_on' => '2026-12-28', 'returns_on' => '2026-12-28', 'distance_km' => '']);
        $this->assertNull($abroad->day_share);
        $this->assertEquals(0, (float) $abroad->allowance);

        // Retiring: the day trip keeps its day allowance; an overnight trip that came back the same day gets the day share instead of nights
        $this->actingAs($this->hodA)->post(route('travel.recommend', $t));
        $this->actingAs($this->ed)->post(route('travel.approve', $t));
        $this->actingAs($this->staffA)->get(route('travel.approval', $t))->assertOk()->assertHeader('content-type', 'application/pdf');
        $kaduna = $this->ask($this->staffA, ['advance_requested' => 0]); // 14–17 Dec, 520 km, a meeting: 3 nights at ₦25,000
        $this->actingAs($this->hodA)->post(route('travel.recommend', $kaduna));
        $this->actingAs($this->ed)->post(route('travel.approve', $kaduna));
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:00'));
        $this->actingAs($this->staffA)->post(route('travel.retire', $t), ['report' => 'Done.', 'returned_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->assertEquals(9000, (float) $t->fresh()->actual_allowance);
        $this->actingAs($this->staffA)->post(route('travel.retire', $kaduna), ['report' => 'Meeting ended early.', 'returned_on' => '2026-12-14'])->assertSessionHasNoErrors();
        $this->assertSame(0, $kaduna->fresh()->actual_nights);
        $this->assertEquals(18750, (float) $kaduna->fresh()->actual_allowance); // 75% of ₦25,000
        $this->actingAs($this->staffA)->get(route('travel.statement', $kaduna))->assertOk();

        // The rules: everyone reads them; Administration & General Services and Super Admins change them, not Accounts or the EC; bands may not overlap; a reason out of use is not offered
        $this->actingAs($this->staffA)->get(route('travel.rates.index'))->assertOk()->assertSee('300 km and over')->assertSee('Training or workshop');
        $band = TravelDayBand::forDistance(320);
        foreach ([$this->staffA, $this->accounts, $this->ec, $this->agsClerk] as $who) {
            $this->actingAs($who)->put(route('travel.day-bands.update', $band), ['km_from' => 300, 'share' => 100])->assertForbidden();
        }
        $this->actingAs($this->ags)->get(route('travel.rates.index'))->assertSee('Remove');
        $this->actingAs($this->accounts)->get(route('travel.rates.index'))->assertDontSee('Remove');
        $this->actingAs($this->ags)->put(route('travel.day-bands.update', $band), ['km_from' => 250, 'share' => 100])->assertSessionHasErrors('km_from');
        $this->actingAs($this->ags)->put(route('travel.day-bands.update', $band), ['km_from' => 300, 'share' => 100])->assertSessionHasNoErrors();
        $this->assertSame(100, TravelDayBand::forDistance(5000)->share);
        $this->actingAs($this->ags)->post(route('travel.day-bands.store'), ['km_from' => 10, 'km_to' => 20, 'share' => 5])->assertSessionHasErrors('km_from');
        $this->actingAs($this->ags)->post(route('travel.reasons.store'), ['name' => 'Revenue drive', 'day_share' => 80])->assertSessionHasNoErrors();
        $drive = TravelReason::where('name', 'Revenue drive')->sole();
        $this->actingAs($this->ags)->put(route('travel.reasons.update', $drive), ['name' => 'Revenue drive', 'day_share' => 80])->assertSessionHasNoErrors();
        $this->assertFalse($drive->fresh()->active);
        $this->actingAs($this->staffB)->post(route('travel.store'), $base + ['distance_km' => 340, 'travel_reason_id' => $drive->id])->assertSessionHasErrors('travel_reason_id');
        $this->actingAs($this->staffB)->get(route('travel.create'))->assertOk()->assertDontSee('Revenue drive');
    }

    public function test_reminders_rates_and_reports(): void
    {
        Notification::fake();
        $t = $this->ask($this->staffA);
        $this->actingAs($this->hodA)->post(route('travel.recommend', $t));
        $this->actingAs($this->ed)->post(route('travel.approve', $t));
        $this->actingAs($this->accounts)->post(route('travel.advance', $t), ['amount' => 90000, 'paid_on' => '2026-12-08', 'reference' => 'PV/1']);
        $waiting = $this->ask($this->staffB, ['departs_on' => '2026-12-21', 'returns_on' => '2026-12-22']);

        // Back on 17 Dec; ten working days to retire: due Thursday 31 Dec (with the default holidays, maybe later). Reminded once overdue, on a Monday
        $due = $t->retireBy();
        Carbon::setTestNow($due->copy()->next(Carbon::MONDAY)->setTime(8, 35));
        Notification::fake();
        $this->artisan('travel:reminders')->assertSuccessful();
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn (OfficeNotice $n) => str_contains($n->detail, 'retirement overdue since'));
        Notification::assertSentTo($this->accounts, OfficeNotice::class, fn (OfficeNotice $n) => str_contains($n->detail, 'not retired in time'));
        Notification::assertSentTo($this->dirB, OfficeNotice::class, fn (OfficeNotice $n) => str_contains($n->detail, 'waiting for you to recommend'));
        $this->assertTrue($t->fresh()->retirementOverdue());
        $this->assertSame(TravelStatus::Recommendation, $waiting->fresh()->status);

        // Rates: everyone reads them; AGS and Super Admins change them; bands may not overlap
        $band = TravelRate::forGrade(8);
        $this->actingAs($this->staffA)->get(route('travel.rates.index'))->assertOk()->assertSee('Senior staff');
        $this->actingAs($this->staffA)->put(route('travel.rates.update', $band), ['label' => 'x', 'gl_from' => 7, 'gl_to' => 12, 'within_state' => 1, 'outside_state' => 1, 'abroad' => 1])->assertForbidden();
        $this->actingAs($this->accounts)->put(route('travel.rates.update', $band), ['label' => 'x', 'gl_from' => 7, 'gl_to' => 12, 'within_state' => 1, 'outside_state' => 1, 'abroad' => 1])->assertForbidden();
        $this->actingAs($this->ags)->put(route('travel.rates.update', $band), ['label' => 'Senior staff', 'gl_from' => 7, 'gl_to' => 13,
            'within_state' => 15000, 'outside_state' => 30000, 'abroad' => 200000])->assertSessionHasErrors('gl_from');
        $this->actingAs($this->admin())->put(route('travel.rates.update', $band), ['label' => 'Senior staff', 'gl_from' => 7, 'gl_to' => 12,
            'within_state' => 15000, 'outside_state' => 30000, 'abroad' => 200000])->assertSessionHasNoErrors();
        $this->assertEquals(30000, TravelRate::forGrade(8)->perNight('outside_state'));
        $this->assertEquals(25000, (float) $t->fresh()->rate); // a request keeps the rate it was made at

        // The two travel settings are kept here too, by the same people
        $this->actingAs($this->accounts)->get(route('travel.rates.index'))->assertSee('10 working days of return');
        $this->actingAs($this->accounts)->put(route('travel.settings.update'), ['travel_retire_days' => 5, 'travel_ec_threshold' => 500000])->assertForbidden();
        $this->actingAs($this->agsClerk)->put(route('travel.settings.update'), ['travel_retire_days' => 5, 'travel_ec_threshold' => 500000])->assertForbidden();
        $this->actingAs($this->ags)->put(route('travel.settings.update'), ['travel_retire_days' => 0, 'travel_ec_threshold' => 500000])->assertSessionHasErrors('travel_retire_days');
        $this->actingAs($this->ags)->put(route('travel.settings.update'), ['travel_retire_days' => 5, 'travel_ec_threshold' => 500000])->assertSessionHasNoErrors();
        $this->assertSame(5, (int) Setting::get('travel_retire_days'));
        $this->actingAs($this->admin())->put(route('travel.settings.update'), ['travel_retire_days' => 10, 'travel_ec_threshold' => 1000000])->assertSessionHasNoErrors();
        $this->assertEquals(1000000, (float) Setting::get('travel_ec_threshold'));
        $this->actingAs($this->admin())->get(route('admin.settings.edit'))->assertOk()->assertDontSee('Estimated cost that needs the EC');

        // Reports: Accounts see everything; a member of staff none
        foreach (['register', 'outstanding', 'spending'] as $report) {
            $this->actingAs($this->accounts)->get(route('travel.reports', ['report' => $report, 'from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk();
        }
        $this->actingAs($this->accounts)->get(route('travel.reports', ['report' => 'outstanding']))->assertSee($t->number);
        $this->actingAs($this->accounts)->get(route('travel.reports', ['report' => 'register', 'from' => '2026-12-01', 'to' => '2026-12-31', 'export' => 'csv']))->assertOk();
        $this->actingAs($this->staffA)->get(route('travel.reports'))->assertForbidden();
        $this->actingAs($this->accounts)->get(route('travel.index', ['status' => 'overdue']))->assertOk()->assertSee($t->number);
        $this->actingAs($this->accounts)->get(route('dashboard'))->assertOk()->assertSee('Advances overdue');
    }
}
