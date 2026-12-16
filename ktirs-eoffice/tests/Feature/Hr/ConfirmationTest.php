<?php

namespace Tests\Feature\Hr;

use App\Enums\ConfirmationStatus;
use App\Enums\Rank;
use App\Models\Confirmation;
use App\Models\Directorate;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Notifications\OfficeNotice;
use App\Services\Hr\ConfirmationService;
use App\Support\HrAccess;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Confirmation of appointment. HCMD stands in for Human Capital Management; the HR officer (role)
 * manages. Staff A (first appointed 2025-01-10) is due on 2027-01-10 with 24 months of probation;
 * Staff A2 was appointed in 2026 and is not yet due; Staff B is already confirmed.
 */
class ConfirmationTest extends DocumentTestCase
{
    /** @var array<int, StaffRecord> */
    private array $records = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00');
        config(['eoffice.hr_department' => 'HCMD']);
        $hcmd = Directorate::factory()->create(['name' => 'Human Capital Management', 'abbreviation' => 'HCMD']);
        $hcmd->update(['head_user_id' => $this->userOfRank(Rank::Director, ['name' => 'Director HCM', 'directorate_id' => $hcmd->id])->id]);
        foreach ([[$this->staffA, '2025-01-10', null], [$this->staffA2, '2026-03-01', null], [$this->staffB, '2020-01-01', '2022-01-01']] as [$u, $first, $confirmed]) {
            $this->records[$u->id] = StaffRecord::factory()->create([
                'user_id' => $u->id, 'surname' => explode(' ', $u->name)[1] ?? 'Officer', 'first_name' => explode(' ', $u->name)[0], 'rank' => $u->rank,
                'directorate_id' => $u->directorate_id, 'department_id' => $u->department_id, 'status' => 'active', 'grade_level' => 7, 'designation' => 'Tax Officer',
                'date_of_first_appointment' => $first, 'date_of_confirmation' => $confirmed,
            ]);
        }
        Notification::fake();
    }

    private function opened(): Confirmation
    {
        $this->actingAs($this->hr)->post(route('hr.confirmations.store'), ['staff_record_id' => $this->records[$this->staffA->id]->id])->assertSessionHasNoErrors();

        return Confirmation::latest('id')->firstOrFail();
    }

    private function reported(string $recommend = 'confirm'): Confirmation
    {
        $c = $this->opened();
        $this->actingAs($c->reporter)->post(route('hr.confirmations.report', $c), [
            'scores' => ['conduct' => 4, 'work' => 4, 'attendance' => 3, 'relations' => 5], 'report' => 'Reliable and keen.', 'head_recommendation' => $recommend,
        ])->assertSessionHasNoErrors();

        return $c->fresh();
    }

    public function test_hr_sees_who_is_due_and_asks_the_head_for_the_report(): void
    {
        $this->actingAs($this->hr)->get(route('hr.confirmations.index'))->assertOk()
            ->assertSee('Due for confirmation')->assertSee($this->records[$this->staffA->id]->displayName());
        $this->assertSame([$this->records[$this->staffA->id]->id], app(ConfirmationService::class)->dueQuery()->pluck('id')->all(),
            'not Staff A2 (not yet due) nor Staff B (already confirmed)');
        $this->actingAs($this->staffA2)->get(route('hr.confirmations.index'))->assertForbidden();

        $c = $this->opened();
        $this->assertMatchesRegularExpression('#^KTIRS/HCMD/CNF/2026/\d{4}$#', $c->number);
        $this->assertSame('2027-01-10', $c->due_on->toDateString());
        $this->assertSame(ConfirmationStatus::ReportRequested, $c->status);
        $this->assertNotNull($c->reporter_id);
        $this->assertNotSame($this->staffA->id, $c->reporter_id);
        Notification::assertSentTo($c->reporter, OfficeNotice::class);

        // Not twice, and the officer is off the due list
        $this->actingAs($this->hr)->post(route('hr.confirmations.store'), ['staff_record_id' => $this->records[$this->staffA->id]->id])->assertSessionHasErrors('staff_record_id');
        $this->assertSame(0, app(ConfirmationService::class)->dueQuery()->count());

        // The officer does not see the record while it runs
        $this->actingAs($this->staffA)->get(route('hr.confirmations.show', $c))->assertForbidden();
        $this->actingAs($this->staffA2)->post(route('hr.confirmations.store'), ['staff_record_id' => $this->records[$this->staffA2->id]->id])->assertForbidden();
    }

    public function test_report_recommendation_and_decision_confirm_the_appointment(): void
    {
        $c = $this->reported();
        $this->assertSame(ConfirmationStatus::Reported, $c->status);
        $this->assertSame(4.0, $c->averageScore());

        $this->actingAs($this->hr)->get(route('hr.confirmations.show', $c))->assertOk()->assertSee('On the record')->assertSee('Reliable and keen.');
        $this->actingAs($this->ec)->post(route('hr.confirmations.decide', $c), ['decision' => 'confirm'])->assertSessionHasErrors('decision');
        $this->actingAs($this->hr)->post(route('hr.confirmations.recommend', $c), ['hr_recommendation' => 'confirm'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->ec, OfficeNotice::class);

        $this->actingAs($this->hr)->post(route('hr.confirmations.decide', $c), ['decision' => 'confirm'])->assertForbidden();
        $this->actingAs($this->ec)->post(route('hr.confirmations.decide', $c), ['decision' => 'confirm', 'effective_on' => '2027-01-10'])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame(ConfirmationStatus::Decided, $c->status);
        $staff = $this->records[$this->staffA->id]->fresh();
        $this->assertSame('2027-01-10', $staff->date_of_confirmation->toDateString());
        $this->assertTrue($staff->history()->where('title', 'Appointment confirmed')->where('reference', $c->number)->exists());
        Notification::assertSentTo($this->staffA, OfficeNotice::class);

        // The officer now sees the decision and the letter, not the head's scores
        $this->actingAs($this->staffA)->get(route('hr.confirmations.show', $c))->assertOk()->assertSee('Confirmed')->assertDontSee('Reliable and keen.');
        $this->actingAs($this->staffA)->get(route('hr.my-record'))->assertOk()->assertSee($c->number);
        $this->actingAs($this->staffA)->get(route('hr.confirmations.letter', $c))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->staffB)->get(route('hr.confirmations.letter', $c))->assertForbidden();
    }

    public function test_extension_starts_a_new_confirmation_for_the_extended_period(): void
    {
        $c = $this->reported('extend');
        $this->actingAs($this->hr)->post(route('hr.confirmations.recommend', $c), ['hr_recommendation' => 'extend', 'extend_months' => 6])->assertSessionHasErrors('hr_note');
        $this->actingAs($this->hr)->post(route('hr.confirmations.recommend', $c), ['hr_recommendation' => 'extend', 'extend_months' => 6, 'hr_note' => 'Punctuality must improve.'])->assertSessionHasNoErrors();
        $this->actingAs($this->ec)->post(route('hr.confirmations.decide', $c), ['decision' => 'extend', 'decision_note' => 'Punctuality must improve.'])->assertSessionHasNoErrors();

        $this->assertSame('extend', $c->fresh()->decision);
        $this->assertNull($this->records[$this->staffA->id]->fresh()->date_of_confirmation);
        $next = Confirmation::where('id', '!=', $c->id)->firstOrFail();
        $this->assertSame(ConfirmationStatus::Due, $next->status);
        $this->assertSame('2027-07-10', $next->due_on->toDateString());
        $this->assertSame(1, $next->extensions);
        $this->actingAs($this->staffA)->get(route('hr.confirmations.letter', $c))->assertOk();
    }

    public function test_the_director_of_hcm_decides_when_the_setting_says_so(): void
    {
        Setting::put('hr_confirmation_approver', 'director');
        $c = $this->reported();
        $this->actingAs($this->hr)->post(route('hr.confirmations.recommend', $c), ['hr_recommendation' => 'confirm'])->assertSessionHasNoErrors();
        $this->actingAs($this->ec)->post(route('hr.confirmations.decide', $c), ['decision' => 'confirm'])->assertForbidden();
        $director = HrAccess::head();
        $this->actingAs($director)->post(route('hr.confirmations.decide', $c), ['decision' => 'confirm'])->assertSessionHasNoErrors();
        $this->assertNotNull($this->records[$this->staffA->id]->fresh()->date_of_confirmation);
    }

    public function test_heads_are_reminded_of_reports_and_hr_of_the_due_list(): void
    {
        $this->travelTo('2026-12-14 08:00'); // a Monday
        $this->artisan('hr:career-reminders')->assertSuccessful();
        Notification::assertSentTo($this->hr, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'due for confirmation'));

        $c = $this->opened();
        $this->travelTo('2027-01-04 08:00'); // a Monday, after the report date
        $this->artisan('hr:career-reminders')->assertSuccessful();
        Notification::assertSentTo($c->reporter, OfficeNotice::class, fn ($n) => $n->headline === 'Confirmation report overdue');
    }
}
