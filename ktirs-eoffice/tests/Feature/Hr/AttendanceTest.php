<?php

namespace Tests\Feature\Hr;

use App\Enums\AttendanceStatus;
use App\Enums\Rank;
use App\Models\AttendanceDay;
use App\Models\AttendanceException;
use App\Models\AttendanceOutsideDuty;
use App\Models\Directorate;
use App\Models\LeaveRecord;
use App\Models\LeaveType;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\TravelRequest;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Hr\AttendanceService;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Officers clock in and out; lateness and leaving early become exceptions once attendance is enforced; each
 * working day is closed after hours (absent, on leave, on duty outside); officers explain and HR decides.
 */
class AttendanceTest extends DocumentTestCase
{
    /** @var array<int, StaffRecord> user id => record */
    private array $records = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 07:55'); // a Monday
        config(['eoffice.hr_department' => 'HCMD']);
        $hcmd = Directorate::factory()->create(['name' => 'Human Capital Management', 'abbreviation' => 'HCMD', 'supervising_ed_id' => $this->ed->id]);
        $hcmd->update(['head_user_id' => $this->userOfRank(Rank::Director, ['name' => 'Director HCM', 'directorate_id' => $hcmd->id])->id]);
        foreach ([$this->staffA, $this->staffA2, $this->staffB, $this->hodA, $this->dirA, $this->ec] as $u) {
            $this->records[$u->id] = StaffRecord::factory()->create([
                'user_id' => $u->id, 'file_number' => 'KT'.$u->id, 'surname' => 'Officer'.$u->id, 'first_name' => explode(' ', $u->name)[0],
                'rank' => $u->rank, 'directorate_id' => $u->directorate_id, 'department_id' => $u->department_id, 'status' => 'active',
            ]);
        }
        Setting::put('attendance_starts_on', '2026-12-01');
        Notification::fake();
    }

    private function service(): AttendanceService
    {
        return app(AttendanceService::class);
    }

    private function dayOf(User $u, string $date = '2026-12-07'): ?AttendanceDay
    {
        return AttendanceDay::where('staff_record_id', $this->records[$u->id]->id)->whereDate('work_date', $date)->first();
    }

    public function test_clocking_in_on_time_and_late_and_out_early(): void
    {
        $this->actingAs($this->staffA)->get(route('attendance.index'))->assertOk()->assertSee('Not clocked in yet')->assertSee('Clock in');
        $this->actingAs($this->staffA)->post(route('attendance.clock-in'))->assertSessionHasNoErrors();
        $this->assertSame(AttendanceStatus::Present, $this->dayOf($this->staffA)->status);
        $this->actingAs($this->staffA)->post(route('attendance.clock-in'))->assertSessionHasErrors('clock');

        $this->travelTo('2026-12-07 08:40');
        $this->actingAs($this->staffA2)->post(route('attendance.clock-in'))->assertSessionHasNoErrors();
        $day = $this->dayOf($this->staffA2);
        $this->assertSame([AttendanceStatus::Late, 40], [$day->status, $day->late_minutes]);
        $late = AttendanceException::where('staff_record_id', $this->records[$this->staffA2->id]->id)->sole();
        $this->assertSame(['late', 40, 'open', '2026-12-09'], [$late->kind->value, $late->minutes, $late->status, $late->explain_by->toDateString()]);

        // Within grace is on time
        $this->travelTo('2026-12-07 08:15');
        $this->actingAs($this->staffB)->post(route('attendance.clock-in'));
        $this->assertSame(AttendanceStatus::Present, $this->dayOf($this->staffB)->status);

        $this->travelTo('2026-12-07 15:00');
        $this->actingAs($this->staffA)->post(route('attendance.clock-out'))->assertSessionHasNoErrors();
        $day = $this->dayOf($this->staffA);
        $this->assertSame([60, 7 * 60 + 5], [$day->early_minutes, $day->worked_minutes]);
        $this->assertTrue(AttendanceException::where('kind', 'early')->where('staff_record_id', $this->records[$this->staffA->id]->id)->exists());
        $this->actingAs($this->staffA)->post(route('attendance.clock-out'))->assertSessionHasErrors('clock');
    }

    public function test_before_the_start_date_times_are_kept_without_exceptions(): void
    {
        Setting::put('attendance_starts_on', '2027-01-04');
        $this->travelTo('2026-12-07 09:30');
        $this->actingAs($this->staffA)->post(route('attendance.clock-in'));
        $this->assertSame(AttendanceStatus::Late, $this->dayOf($this->staffA)->status);
        $this->assertSame(0, AttendanceException::count());
        $this->travelTo('2026-12-07 17:35');
        $this->service()->closeDay(today());
        $this->assertNull($this->dayOf($this->staffB));
    }

    public function test_the_office_network_setting_limits_where_one_clocks_in(): void
    {
        Setting::put('attendance_networks', '10.20.0.0/16');
        $this->actingAs($this->staffA)->post(route('attendance.clock-in'))->assertSessionHasErrors('clock');
        $this->actingAs($this->staffA)->withServerVariables(['REMOTE_ADDR' => '10.20.3.4'])->post(route('attendance.clock-in'))->assertSessionHasNoErrors();
    }

    public function test_closing_the_day_marks_absence_leave_and_outside_duty(): void
    {
        $type = LeaveType::firstOrCreate(['code' => 'ANNUAL'], ['name' => 'Annual leave', 'days_junior' => 21, 'days_senior' => 30, 'working_days' => true, 'is_active' => true, 'sort' => 1]);
        $this->records[$this->staffA2->id]->leaveRecords()->create(['leave_type_id' => $type->id, 'year' => 2026,
            'start_date' => '2026-12-07', 'end_date' => '2026-12-11', 'resumption_date' => '2026-12-14', 'days' => 5, 'status' => 'granted']);
        AttendanceOutsideDuty::create(['staff_record_id' => $this->records[$this->hodA->id]->id, 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-07',
            'place' => 'Funtua', 'reason' => 'Field audit', 'status' => 'confirmed', 'requested_by' => $this->dirA->id]);
        $this->actingAs($this->staffA)->post(route('attendance.clock-in'));

        $this->travelTo('2026-12-07 17:35');
        $this->artisan('attendance:close-day')->assertSuccessful();

        $this->assertSame(AttendanceStatus::OnLeave, $this->dayOf($this->staffA2)->status);
        $this->assertSame(AttendanceStatus::OutsideDuty, $this->dayOf($this->hodA)->status);
        $this->assertSame(AttendanceStatus::Absent, $this->dayOf($this->staffB)->status);
        $this->assertNull($this->dayOf($this->ec), 'The EC does not clock in by default');
        $this->assertTrue(AttendanceException::where('kind', 'no_clock_out')->where('staff_record_id', $this->records[$this->staffA->id]->id)->exists());
        $this->assertTrue(AttendanceException::where('kind', 'absent')->where('staff_record_id', $this->records[$this->staffB->id]->id)->exists());
        Notification::assertSentTo($this->staffB, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'explain'));

        // Running it again changes nothing and tells nobody twice
        $before = AttendanceException::count();
        $this->service()->closeDay(today());
        $this->assertSame($before, AttendanceException::count());

        // Weekends and holidays are not closed
        $this->assertSame(0, $this->service()->closeDay(today()->next('Saturday'))['absent']);
    }

    public function test_an_officer_explains_and_hr_decides(): void
    {
        $this->travelTo('2026-12-07 17:35');
        $this->service()->closeDay(today());
        $ex = AttendanceException::where('staff_record_id', $this->records[$this->staffB->id]->id)->sole();

        $this->actingAs($this->staffA)->post(route('attendance.explain', $ex), ['explanation' => 'Not mine to explain'])->assertForbidden();
        $this->actingAs($this->staffB)->post(route('attendance.explain', $ex), ['explanation' => 'I was at the hospital with my child.'])->assertSessionHasNoErrors();
        $this->assertSame('explained', $ex->fresh()->status);

        $this->actingAs($this->staffA)->get(route('attendance.exceptions'))->assertForbidden();
        $this->actingAs($this->hr)->get(route('attendance.exceptions'))->assertOk()->assertSee('I was at the hospital');
        $this->actingAs($this->staffB)->post(route('attendance.resolve', $ex), ['resolution' => 'excused'])->assertForbidden();
        $this->actingAs($this->hr)->post(route('attendance.resolve', $ex), ['resolution' => 'excused', 'note' => 'Accepted'])->assertSessionHasNoErrors();
        $this->assertSame(['resolved', 'excused'], [$ex->fresh()->status, $ex->fresh()->resolution->value]);
        $this->assertSame(AttendanceStatus::Excused, $this->dayOf($this->staffB)->status);
        Notification::assertSentTo($this->staffB, OfficeNotice::class, fn ($n) => $n->headline === 'HR decided on your attendance');
        $this->actingAs($this->staffB)->post(route('attendance.explain', $ex), ['explanation' => 'More words here'])->assertSessionHasErrors('explanation');
    }

    public function test_an_absence_counted_as_leave_takes_a_day_of_annual_leave(): void
    {
        LeaveType::firstOrCreate(['code' => 'ANNUAL'], ['name' => 'Annual leave', 'days_junior' => 21, 'days_senior' => 30, 'working_days' => true, 'is_active' => true, 'sort' => 1]);
        $this->travelTo('2026-12-07 17:35');
        $this->service()->closeDay(today());
        $ex = AttendanceException::where('staff_record_id', $this->records[$this->staffB->id]->id)->sole();
        $this->actingAs($this->hr)->post(route('attendance.resolve', $ex), ['resolution' => 'leave'])->assertSessionHasNoErrors();
        $leave = LeaveRecord::findOrFail($ex->fresh()->leave_record_id);
        $this->assertSame(['2026-12-07', 1, '2026-12-08'], [$leave->start_date->toDateString(), $leave->days, $leave->resumption_date->toDateString()]);
        $this->assertSame(AttendanceStatus::OnLeave, $this->dayOf($this->staffB)->status);
    }

    public function test_outside_duty_is_confirmed_by_the_head_and_clears_the_absence(): void
    {
        $this->travelTo('2026-12-07 17:35');
        $this->service()->closeDay(today());
        $this->assertSame(AttendanceStatus::Absent, $this->dayOf($this->staffA)->status);

        $this->actingAs($this->staffA)->post(route('attendance.outside.store'), ['starts_on' => '2026-12-07', 'ends_on' => '2026-12-08', 'place' => 'Daura area office', 'reason' => 'Revenue drive'])
            ->assertSessionHasNoErrors();
        $duty = AttendanceOutsideDuty::sole();
        $this->assertSame(['pending', $this->hodA->id], [$duty->status, $duty->confirmer_id]);
        Notification::assertSentTo($this->hodA, OfficeNotice::class, fn ($n) => $n->headline === 'Official duty to confirm');

        $this->actingAs($this->staffB)->post(route('attendance.outside.decide', $duty), ['decision' => 'confirm'])->assertForbidden();
        $this->actingAs($this->hodA)->post(route('attendance.outside.decide', $duty), ['decision' => 'decline'])->assertSessionHasErrors('note');
        $this->actingAs($this->hodA)->get(route('attendance.outside'))->assertOk()->assertSee('Daura area office');
        $this->actingAs($this->hodA)->post(route('attendance.outside.decide', $duty), ['decision' => 'confirm'])->assertSessionHasNoErrors();

        $this->assertSame(AttendanceStatus::OutsideDuty, $this->dayOf($this->staffA)->status);
        $this->assertSame('outside_duty', AttendanceException::where('staff_record_id', $this->records[$this->staffA->id]->id)->sole()->resolution->value);

        // The next day is marked as outside duty at the close
        $this->travelTo('2026-12-08 17:35');
        $this->service()->closeDay(today());
        $this->assertSame(AttendanceStatus::OutsideDuty, $this->dayOf($this->staffA, '2026-12-08')->status);
    }

    public function test_a_head_records_outside_duty_and_a_day_for_their_people_but_not_others(): void
    {
        $this->actingAs($this->hodA)->post(route('attendance.outside.store'), ['staff_record_id' => $this->records[$this->staffA->id]->id, 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-07', 'place' => 'Court', 'reason' => 'Witness'])
            ->assertSessionHasNoErrors();
        $this->assertSame('confirmed', AttendanceOutsideDuty::sole()->status);
        $this->actingAs($this->hodA)->post(route('attendance.outside.store'), ['staff_record_id' => $this->records[$this->staffB->id]->id, 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-07', 'place' => 'X', 'reason' => 'Y'])
            ->assertForbidden();

        $this->travelTo('2026-12-08 10:00');
        $this->service()->closeDay(today()->subDay());
        $this->assertSame(AttendanceStatus::Absent, $this->dayOf($this->staffA2)->status);
        $this->actingAs($this->hodA)->post(route('attendance.record.store'), ['staff_record_id' => $this->records[$this->staffA2->id]->id, 'work_date' => '2026-12-07', 'clock_in' => '08:00', 'note' => 'x'])
            ->assertForbidden(); // not in HOD A's unit
        $this->actingAs($this->dirA)->get(route('attendance.record', ['staff' => $this->records[$this->staffA2->id]->id, 'date' => '2026-12-07']))->assertOk();
        $this->actingAs($this->dirA)->post(route('attendance.record.store'), ['staff_record_id' => $this->records[$this->staffA2->id]->id, 'work_date' => '2026-12-07',
            'clock_in' => '07:50', 'clock_out' => '16:05', 'note' => 'Signed the paper register'])->assertSessionHasNoErrors();
        $day = $this->dayOf($this->staffA2);
        $this->assertSame([AttendanceStatus::Present, 8 * 60 + 15, $this->dirA->id], [$day->status, $day->worked_minutes, $day->recorded_by]);
        $this->assertSame('resolved', AttendanceException::where('staff_record_id', $this->records[$this->staffA2->id]->id)->where('kind', 'absent')->sole()->status);

        $this->actingAs($this->hodA)->post(route('attendance.record.store'), ['staff_record_id' => $this->records[$this->staffB->id]->id, 'work_date' => '2026-12-07', 'clock_in' => '08:00', 'note' => 'x'])->assertForbidden();
        $this->actingAs($this->staffA)->post(route('attendance.record.store'), ['staff_record_id' => $this->records[$this->staffA->id]->id, 'work_date' => '2026-12-07', 'clock_in' => '08:00', 'note' => 'x'])->assertForbidden();
    }

    public function test_approved_travel_counts_as_outside_duty(): void
    {
        TravelRequest::create(['number' => 'TR/1', 'traveller_id' => $this->staffB->id, 'created_by' => $this->staffB->id, 'purpose' => 'Workshop', 'destination' => 'Kano',
            'scope' => 'outside_state', 'departs_on' => '2026-12-06', 'returns_on' => '2026-12-08', 'mode' => 'road', 'status' => 'approved']);
        $this->travelTo('2026-12-07 17:35');
        $this->service()->closeDay(today());
        $this->assertSame(AttendanceStatus::OutsideDuty, $this->dayOf($this->staffB)->status);
    }

    public function test_registers_are_limited_to_ones_own_people_and_export(): void
    {
        $this->actingAs($this->staffA)->post(route('attendance.clock-in'));
        $this->actingAs($this->staffA)->get(route('attendance.register'))->assertForbidden();
        $this->actingAs($this->hodA)->get(route('attendance.register'))->assertOk()->assertSee($this->records[$this->staffA->id]->formalName())
            ->assertDontSee($this->records[$this->staffB->id]->formalName());
        $this->actingAs($this->hr)->get(route('attendance.register'))->assertOk()->assertSee($this->records[$this->staffB->id]->formalName());
        $this->actingAs($this->hr)->get(route('attendance.month'))->assertOk()->assertSee('Monthly register');
        $this->actingAs($this->hr)->get(route('attendance.summary'))->assertOk();
        $csv = $this->actingAs($this->hr)->get(route('attendance.month', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('KT'.$this->staffA->id, $csv);
        $this->actingAs($this->hr)->get(route('attendance.month', ['export' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->hr)->get(route('attendance.register', ['export' => 'csv']))->assertOk();
        $this->actingAs($this->hr)->get(route('attendance.summary', ['export' => 'csv', 'sort' => 'late']))->assertOk();
    }

    public function test_reminders_and_dashboard(): void
    {
        $this->travelTo('2026-12-07 17:35');
        $this->service()->closeDay(today());
        $this->travelTo('2026-12-09 09:10');
        $this->artisan('attendance:reminders')->assertSuccessful();
        Notification::assertSentTo($this->staffB, OfficeNotice::class, fn ($n) => $n->headline === 'Explain your attendance today');
        $this->assertNotNull(AttendanceException::where('staff_record_id', $this->records[$this->staffB->id]->id)->value('reminded_at'));

        $this->actingAs($this->staffA)->get(route('dashboard'))->assertOk()->assertSee('Clock in');
        $this->actingAs($this->hr)->get(route('dashboard'))->assertOk()->assertSee('Attendance today');
    }
}
