<?php

namespace Tests\Feature\Hr;

use App\Enums\MovementAction;
use App\Enums\Rank;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\StaffRecord;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

class StaffRecordTest extends HrTestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'file_number' => 'KT40001', 'surname' => 'Danjuma', 'first_name' => 'Bilkisu', 'gender' => 'female',
            'date_of_birth' => '1990-05-04', 'employment_type' => 'permanent', 'rank' => 'staff', 'grade_level' => 9, 'step' => 1,
            'designation' => 'Tax Officer I', 'date_of_first_appointment' => '2015-01-02', 'directorate_id' => $this->a->id,
            'department_id' => $this->deptA->id, 'nin' => '12345678901', 'bank_account_number' => '0123456789',
        ], $overrides);
    }

    public function test_hr_registers_a_staff_member_who_then_appears_for_ict(): void
    {
        $this->actingAs($this->hr)->get(route('hr.staff.create'))->assertOk();
        $this->actingAs($this->hr)->post(route('hr.staff.store'), $this->payload())->assertRedirect();

        $record = StaffRecord::where('file_number', 'KT40001')->firstOrFail();
        $this->assertSame('active', $record->status->value);
        $this->assertNull($record->user_id);
        $this->assertSame($this->a->id, $record->directorate_id);
        $this->assertSame($this->hr->id, $record->created_by);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'hr', 'subject_id' => $record->id, 'event' => 'created']);
        // Sensitive values never go into the audit log
        $this->assertDatabaseMissing('activity_log', ['log_name' => 'hr', 'properties' => '%12345678901%']);
        $this->assertStringNotContainsString('12345678901', Activity::where('log_name', 'hr')->get()->toJson());
    }

    public function test_registration_is_validated(): void
    {
        $this->actingAs($this->hr)->post(route('hr.staff.store'), $this->payload([
            'file_number' => $this->staffA->staff_id, 'nin' => '123', 'date_of_birth' => now()->subYears(10)->toDateString(),
            'department_id' => Department::factory()->create()->id,
        ]))->assertSessionHasErrors(['file_number', 'nin', 'date_of_birth']);

        $this->actingAs($this->hr)->post(route('hr.staff.store'), $this->payload([
            'department_id' => Department::factory()->create()->id,
        ]))->assertSessionHasErrors('department_id');
    }

    public function test_only_hr_can_register_or_edit(): void
    {
        foreach ([$this->staffA, $this->dirA, $this->ec] as $user) {
            $this->actingAs($user)->get(route('hr.staff.create'))->assertForbidden();
            $this->actingAs($user)->post(route('hr.staff.store'), $this->payload())->assertForbidden();
            $this->actingAs($user)->get(route('hr.staff.edit', $this->record($this->staffB)))->assertForbidden();
        }
    }

    public function test_hr_cannot_change_their_own_record(): void
    {
        $own = $this->record($this->hr);
        $this->actingAs($this->hr)->get(route('hr.staff.edit', $own))->assertForbidden();
        $this->actingAs($this->hr)->patch(route('hr.staff.status', $own), ['status' => 'retired', 'status_date' => today()->toDateString()])->assertForbidden();
        $this->actingAs($this->hr2)->get(route('hr.staff.edit', $own))->assertOk();
    }

    public function test_blood_group_is_one_of_the_eight_groups(): void
    {
        $record = $this->record($this->staffA);
        $base = ['file_number' => $record->file_number, 'surname' => 'Abdullahi', 'first_name' => 'Kabir', 'rank' => 'staff'];

        $this->actingAs($this->hr)->put(route('hr.staff.update', $record), $this->payload($base + ['blood_group' => 'C+']))->assertSessionHasErrors('blood_group');
        $this->actingAs($this->hr)->put(route('hr.staff.update', $record), $this->payload($base + ['blood_group' => 'AB-']))->assertSessionHasNoErrors();
        $this->assertSame('AB-', $record->fresh()->blood_group);
        $this->actingAs($this->hr)->get(route('hr.staff.show', $record))->assertOk()->assertSee('Blood group')->assertSee('AB-');
    }

    public function test_editing_the_record_updates_the_login_account(): void
    {
        $record = $this->record($this->staffA);
        $data = $this->payload(['file_number' => $record->file_number, 'surname' => 'Abdullahi', 'first_name' => 'Kabir', 'rank' => 'hod', 'designation' => 'Principal Tax Officer', 'phone' => '08011112222']);

        $this->actingAs($this->hr)->put(route('hr.staff.update', $record), $data)->assertRedirect(route('hr.staff.show', $record));

        $user = $this->staffA->fresh();
        $this->assertSame('Kabir Abdullahi', $user->name);
        $this->assertSame(Rank::HeadOfDepartment, $user->rank);
        $this->assertSame('Principal Tax Officer', $user->designation);
        $this->assertSame('08011112222', $user->phone);
        // The posting is not changed by editing (it goes through Post / redeploy)
        $this->assertSame($this->a->id, $user->directorate_id);
    }

    public function test_roll_visibility_follows_headship_and_roles(): void
    {
        $recA = $this->record($this->staffA);
        $recB = $this->record($this->staffB);

        // Staff see only their own record
        $this->actingAs($this->staffA)->get(route('hr.staff.index'))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('hr.staff.show', $recA))->assertOk();
        $this->actingAs($this->staffA)->get(route('hr.staff.show', $recB))->assertForbidden();

        // A Director sees their directorate's roll only, without personal details
        $recA->update(['nin' => '55555555555']);
        $this->actingAs($this->dirA)->get(route('hr.staff.index'))->assertOk()->assertSee($recA->formalName())->assertDontSee($recB->formalName());
        $this->actingAs($this->dirA)->get(route('hr.staff.show', $recA))->assertOk()->assertDontSee('55555555555');
        $this->actingAs($this->dirA)->get(route('hr.staff.show', $recB))->assertForbidden();

        // HR and the person themselves see personal details; the EC sees the whole roll
        $this->actingAs($this->hr)->get(route('hr.staff.show', $recA))->assertOk()->assertSee('55555555555');
        $this->actingAs($this->staffA)->get(route('hr.staff.show', $recA))->assertSee('55555555555');
        $this->actingAs($this->ec)->get(route('hr.staff.index'))->assertSee($recB->formalName());
        $this->actingAs($this->ec)->get(route('hr.staff.show', $recA))->assertDontSee('55555555555');
    }

    public function test_nominal_roll_filters_and_exports(): void
    {
        $this->record($this->staffB)->update(['grade_level' => 14]);

        $this->actingAs($this->hr)->get(route('hr.staff.index', ['directorate' => $this->b->id, 'grade_from' => 13]))
            ->assertOk()->assertSee($this->record($this->staffB)->formalName())->assertDontSee($this->record($this->staffA)->formalName());

        $csv = $this->actingAs($this->hr)->get(route('hr.staff.index', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Date of birth', $csv);
        $this->assertStringContainsString($this->record($this->staffA)->file_number, $csv);

        $csv = $this->actingAs($this->ec)->get(route('hr.staff.index', ['export' => 'csv']))->streamedContent();
        $this->assertStringNotContainsString('Date of birth', $csv);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'hr', 'event' => 'export']);
    }

    public function test_csv_export_neutralises_formulas(): void
    {
        $this->record($this->staffA)->update(['designation' => '=HYPERLINK("http://x")']);
        $csv = $this->actingAs($this->hr)->get(route('hr.staff.index', ['export' => 'csv']))->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_photo_is_reencoded_and_served_privately(): void
    {
        $record = $this->record($this->staffA);
        $data = $this->payload(['file_number' => $record->file_number, 'photo' => UploadedFile::fake()->image('me.png', 800, 1000)]);
        $this->actingAs($this->hr)->put(route('hr.staff.update', $record), $data)->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertStringEndsWith('.jpg', $record->photo_path);
        Storage::disk('local')->assertExists($record->photo_path);
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($record->photo_path));
        $this->assertSame(600, max($w, $h));

        $this->actingAs($this->staffA)->get(route('hr.staff.photo', $record))->assertOk();
        $this->actingAs($this->staffB)->get(route('hr.staff.photo', $record))->assertForbidden();
    }

    public function test_promotion_updates_grade_designation_and_rank(): void
    {
        $record = $this->record($this->staffA);
        $record->update(['grade_level' => 12, 'step' => 4]);

        $this->actingAs($this->hr)->post(route('hr.staff.history.store', $record), [
            'kind' => 'promotion', 'event_date' => '2027-01-01', 'new_grade_level' => 13, 'new_designation' => 'Assistant Director', 'new_rank' => 'hod',
        ])->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertSame(13, $record->grade_level);
        $this->assertSame(1, $record->step);
        $this->assertSame('Assistant Director', $this->staffA->fresh()->designation);
        $this->assertSame(Rank::HeadOfDepartment, $this->staffA->fresh()->rank);
        $entry = $record->history()->first();
        $this->assertSame(12, $entry->data['before']['grade_level']);
        $this->assertStringContainsString('GL 12 to GL 13', $entry->title);

        // Promotions stay on the record
        $this->actingAs($this->hr)->delete(route('hr.staff.history.destroy', [$record, $entry]))->assertStatus(422);
    }

    public function test_next_of_kin_qualifications_and_personnel_file(): void
    {
        $record = $this->record($this->staffA);
        $this->actingAs($this->hr)->post(route('hr.staff.kin.store', $record), ['name' => 'Hauwa Musa', 'relationship' => 'Wife', 'phone' => '0803'])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('hr.staff.qualifications.store', $record), ['qualification' => 'HND', 'course' => 'Accountancy', 'year_obtained' => 2012])->assertSessionHasNoErrors();

        $tmp = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($tmp, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->actingAs($this->hr)->post(route('hr.staff.documents.store', $record), [
            'category' => 'appointment', 'files' => [new UploadedFile($tmp, 'appointment.pdf', 'application/pdf', null, true)],
        ])->assertSessionHasNoErrors();

        $file = $record->attachments()->firstOrFail();
        $this->assertSame('appointment', $file->category);
        $this->actingAs($this->staffA)->get(route('hr.staff.documents.show', [$record, $file]))->assertOk();
        $this->actingAs($this->dirA)->get(route('hr.staff.documents.show', [$record, $file]))->assertForbidden();
        // A personnel file is not reachable through the document attachment route
        $this->actingAs($this->hr)->get(route('attachments.show', $file))->assertForbidden();

        $this->assertCount(1, $record->nextOfKin);
        $this->assertCount(1, $record->qualifications);
    }

    public function test_retirement_closes_the_login_and_hands_over_open_items(): void
    {
        $doc = $this->sent($this->staffA2, $this->staffA);
        $record = $this->record($this->staffA);

        $this->actingAs($this->hr)->patch(route('hr.staff.status', $record), ['status' => 'retired', 'status_date' => today()->toDateString()])
            ->assertSessionHasErrors('handover_to_id');

        $this->actingAs($this->hr)->patch(route('hr.staff.status', $record), [
            'status' => 'retired', 'status_date' => today()->toDateString(), 'status_note' => 'Statutory', 'handover_to_id' => $this->staffA2->id,
        ])->assertSessionHasNoErrors();

        $this->assertFalse($this->staffA->fresh()->is_active);
        $doc->refresh();
        $this->assertSame($this->staffA2->id, $doc->current_holder_id);
        $last = $doc->movements()->reorder('id', 'desc')->first();
        $this->assertSame(MovementAction::HandedOver, $last->action);
        $this->assertSame($this->staffA->id, $last->from_user_id);
        $this->assertSame($this->hr->id, $last->acted_by_id);
        $this->assertStringContainsString('Retired', $record->history()->first()->title);

        // Back in service: the login reopens
        $this->actingAs($this->hr)->patch(route('hr.staff.status', $record), ['status' => 'active', 'status_date' => today()->toDateString()]);
        $this->assertTrue($this->staffA->fresh()->is_active);
    }

    public function test_leaving_ends_headship_and_delegations(): void
    {
        Delegation::create(['principal_id' => $this->dirA->id, 'delegate_id' => $this->staffA2->id, 'starts_on' => today(), 'is_active' => true, 'created_by' => $this->dirA->id]);

        $this->actingAs($this->hr)->patch(route('hr.staff.status', $this->record($this->dirA)), ['status' => 'deceased', 'status_date' => today()->toDateString()])
            ->assertSessionHasNoErrors();

        $this->assertNull($this->a->fresh()->head_user_id);
        $this->assertFalse(Delegation::first()->is_active);
    }

    public function test_csv_import_checks_every_row_first(): void
    {
        $bad = "file_number,surname,first_name,gender,rank,directorate,date_of_birth\nKT1,Ali,Musa,m,staff,DIRA,1980-01-01\nKT2,Sani,Amina,x,boss,NOPE,31/02/1990\n";
        $this->actingAs($this->hr)->post(route('hr.staff.import.store'), ['file' => UploadedFile::fake()->createWithContent('s.csv', $bad)])
            ->assertOk()->assertSee('gender must be male or female')->assertSee('department &quot;NOPE&quot; not found', false);
        $this->assertNull(StaffRecord::where('file_number', 'KT1')->first());

        $good = "\xEF\xBB\xBFfile_number,surname,first_name,gender,rank,directorate,department,grade_level,date_of_first_appointment\nKT1,Ali,Musa,m,staff,DIRA,Assessment,7,01/06/2010\nKT2,Sani,Amina,female,director,dirb,,15,2001-03-05\n";
        $this->actingAs($this->hr)->post(route('hr.staff.import.store'), ['file' => UploadedFile::fake()->createWithContent('s.csv', $good)])
            ->assertRedirect();
        $musa = StaffRecord::where('file_number', 'KT1')->firstOrFail();
        $this->assertSame($this->deptA->id, $musa->department_id);
        $this->assertSame('2010-06-01', $musa->date_of_first_appointment->toDateString());
        $this->assertSame(Rank::Director, StaffRecord::where('file_number', 'KT2')->first()->rank);
    }

    public function test_retirement_date_is_the_earlier_of_age_and_service(): void
    {
        $r = new StaffRecord(['date_of_birth' => '1970-06-01', 'date_of_first_appointment' => '1992-01-01']);
        $this->assertSame('2027-01-01', $r->retirementDate()->toDateString()); // 35 years of service first

        $r = new StaffRecord(['date_of_birth' => '1970-06-01', 'date_of_first_appointment' => '2000-01-01']);
        $this->assertSame('2030-06-01', $r->retirementDate()->toDateString()); // age 60 first
    }

    public function test_hr_pages_render(): void
    {
        Carbon::setTestNow('2027-03-10 10:00');
        $this->record($this->staffB)->update(['date_of_birth' => '1967-06-01']);

        $this->actingAs($this->hr)->get(route('hr.dashboard'))->assertOk()->assertSee('Retiring soon');
        $this->actingAs($this->hr)->get(route('hr.reports.strength'))->assertOk()->assertSee('Directorate A');
        $this->actingAs($this->hr)->get(route('hr.reports.retirements'))->assertOk()->assertSee($this->record($this->staffB)->formalName());
        $this->actingAs($this->hr)->get(route('hr.leave-types.index'))->assertOk()->assertSee('Annual leave');
        $this->actingAs($this->hr)->get(route('hr.staff.show', $this->record($this->staffA)))->assertOk();
        $this->actingAs($this->staffA)->get(route('hr.my-record'))->assertOk()->assertSee('Apply for leave');
        $this->actingAs($this->staffA)->get(route('hr.dashboard'))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('hr.leave-types.index'))->assertForbidden();

        $this->artisan('hr:retirement-reminders')->assertSuccessful();
        $this->assertSame(1, $this->hr->notifications()->count());
        Carbon::setTestNow();
    }

    public function test_user_without_hr_record_sees_a_notice(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('hr.my-record'))->assertOk()->assertSee('not yet linked to an HR record');
    }
}
