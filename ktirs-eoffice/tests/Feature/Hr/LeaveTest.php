<?php

namespace Tests\Feature\Hr;

use App\Enums\DocumentStatus;
use App\Enums\MovementAction;
use App\Models\Document;
use App\Models\LeaveRecord;
use App\Models\Setting;
use App\Services\Hr\LeaveService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class LeaveTest extends HrTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-01 09:00'); // a Monday
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function apply(array $meta, array $overrides = [])
    {
        return $this->actingAs($this->staffA)->post(route('documents.store'), array_merge([
            'intent' => 'send', 'type' => 'leave', 'subject' => '', 'urgency' => 'normal', 'is_confidential' => '1',
            'addressed_to_id' => $this->dirA->id,
            'meta' => $meta + ['leave_type_id' => $this->leaveType('ANNUAL')->id],
        ], $overrides));
    }

    public function test_working_days_skip_weekends_and_holidays(): void
    {
        $annual = $this->leaveType('ANNUAL');
        $this->assertSame(10, LeaveService::days($annual, Carbon::parse('2027-03-01'), Carbon::parse('2027-03-12')));
        Setting::updateOrCreate(['key' => 'public_holidays'], ['value' => '2027-03-03']);
        Cache::forget(Setting::CACHE_KEY);
        $this->assertSame(9, LeaveService::days($annual, Carbon::parse('2027-03-01'), Carbon::parse('2027-03-12')));
        $this->assertSame('2027-03-15', LeaveService::resumption(Carbon::parse('2027-03-12'))->toDateString());
        $this->assertSame(12, LeaveService::days($this->leaveType('MATERNITY'), Carbon::parse('2027-03-01'), Carbon::parse('2027-03-12')));
    }

    public function test_full_leave_flow_staff_director_hr(): void
    {
        $this->apply(['start_date' => '2027-03-08', 'end_date' => '2027-03-19', 'relief_user_id' => $this->staffA2->id])->assertSessionHasNoErrors();
        $doc = Document::latest('id')->firstOrFail();
        $this->assertSame('Application for annual leave', $doc->subject);
        $this->assertStringContainsString('/LV/', $doc->reference);

        // HR cannot grant before the Director's approval
        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'forward', 'to_user_id' => $this->hr->id]);
        $this->actingAs($this->hr)->get(route('documents.show', $doc))->assertOk()->assertSee('Grant leave')->assertSee('has not yet been approved');
        $this->actingAs($this->hr)->post(route('documents.grant-leave', $doc), [
            'leave_type_id' => $this->leaveType('ANNUAL')->id, 'start_date' => '2027-03-08', 'end_date' => '2027-03-19', 'signing_secret' => 'Password123',
        ])->assertSessionHasErrors('grant');
        $this->actingAs($this->hr)->post(route('documents.act', $doc), ['action' => 'return', 'to_user_id' => $this->dirA->id, 'minute' => 'Approval first please']);

        $this->actingAs($this->dirA)->post(route('documents.act', $doc), [
            'action' => 'approve', 'to_user_id' => $this->hr->id, 'minute' => 'Recommended', 'signing_secret' => 'Password123',
        ])->assertSessionHasNoErrors();

        // Wrong PIN, then grant (shortened by one day)
        $grant = ['leave_type_id' => $this->leaveType('ANNUAL')->id, 'start_date' => '2027-03-08', 'end_date' => '2027-03-18'];
        $this->actingAs($this->hr)->post(route('documents.grant-leave', $doc), $grant + ['signing_secret' => 'wrong'])->assertSessionHasErrors('signing_secret');
        $this->actingAs($this->hr)->post(route('documents.grant-leave', $doc), $grant + ['signing_secret' => 'Password123'])
            ->assertRedirect(route('documents.show', $doc));

        $record = LeaveRecord::firstOrFail();
        $this->assertSame(9, $record->days);
        $this->assertSame('2027-03-19', $record->resumption_date->toDateString());
        $this->assertSame($this->staffA2->id, $record->relief_user_id);
        $this->assertSame($doc->id, $record->document_id);

        $doc->refresh();
        $this->assertSame(DocumentStatus::Approved, $doc->status);
        $this->assertNull($doc->current_holder_id);
        $this->assertSame(MovementAction::LeaveGranted, $doc->movements()->reorder('id', 'desc')->first()->action);
        $this->assertSame('hr', $doc->signatures()->reorder('id', 'desc')->first()->kind);
        $this->assertSame(2, $doc->pdfs()->count());
        $this->assertTrue($this->staffA->notifications()->where('data->action', 'leave_granted')->exists());

        $this->assertSame(30 - 9, $this->record($this->staffA)->leaveBalance($this->leaveType('ANNUAL')));
        $this->actingAs($this->staffA)->get(route('documents.show', $doc))->assertOk()->assertSee('LEAVE GRANTED');
        $this->actingAs($this->staffA)->get(route('documents.pdf', $doc))->assertOk();

        // Register and calendar
        $this->actingAs($this->hr)->get(route('hr.leave.index'))->assertOk()->assertSee($doc->reference);
        $this->actingAs($this->hr)->get(route('hr.leave.calendar', ['month' => '2027-03']))->assertOk()->assertSee($this->record($this->staffA)->formalName());
        $this->travelTo(Carbon::parse('2027-03-10'));
        $this->assertTrue((bool) $this->record($this->staffA)->currentLeave());
    }

    public function test_application_checks_balance_gender_overlap_and_documents(): void
    {
        $this->apply(['start_date' => '2027-03-01', 'end_date' => '2027-05-28'])->assertSessionHasErrors('meta.end_date'); // > 30 days
        $this->apply(['leave_type_id' => $this->leaveType('MATERNITY')->id, 'start_date' => '2027-03-01', 'end_date' => '2027-03-05'])
            ->assertSessionHasErrors('meta.leave_type_id');
        $this->apply(['leave_type_id' => $this->leaveType('SICK')->id, 'start_date' => '2027-03-01', 'end_date' => '2027-03-02'])
            ->assertSessionHasErrors('attachments');
        $this->apply(['start_date' => '2027-03-06', 'end_date' => '2027-03-07'])->assertSessionHasErrors('meta.end_date'); // weekend only
        $this->apply([])->assertSessionHasErrors(['meta.start_date', 'meta.end_date']);

        app(LeaveService::class)->record($this->record($this->staffA), $this->leaveType('CASUAL'), Carbon::parse('2027-03-10'), Carbon::parse('2027-03-11'), $this->hr);
        $this->apply(['start_date' => '2027-03-08', 'end_date' => '2027-03-12'])->assertSessionHasErrors('meta.start_date');

        $this->assertSame(0, Document::where('type', 'leave')->whereNotNull('reference')->count());
    }

    public function test_staff_without_hr_record_cannot_apply(): void
    {
        $this->record($this->staffA)->forceDelete();
        $this->apply(['start_date' => '2027-03-08', 'end_date' => '2027-03-09'])->assertSessionHasErrors('type');
    }

    public function test_hr_cannot_grant_their_own_leave(): void
    {
        $doc = $this->draft($this->hr, ['type' => 'leave', 'subject' => 'Leave', 'meta' => ['leave_type_id' => $this->leaveType('ANNUAL')->id, 'start_date' => '2027-03-08', 'end_date' => '2027-03-09']]);
        $this->flow()->send($doc, $this->hr, $this->hr, $this->dirB);
        $this->flow()->approve($doc->fresh(), $this->dirB, $this->dirB, 'ok', $this->hr2);
        $this->flow()->forward($doc->fresh(), $this->hr2, $this->hr2, $this->hr, 'back to you');

        $this->actingAs($this->hr)->get(route('documents.show', $doc))->assertOk()->assertDontSee(route('documents.grant-leave', $doc));
        $this->actingAs($this->hr)->post(route('documents.grant-leave', $doc), [
            'leave_type_id' => $this->leaveType('ANNUAL')->id, 'start_date' => '2027-03-08', 'end_date' => '2027-03-09', 'signing_secret' => 'Password123',
        ])->assertSessionHasErrors('grant');
        $this->assertSame(0, LeaveRecord::count());
    }

    public function test_non_hr_holder_cannot_grant(): void
    {
        $doc = $this->draft($this->staffA, ['type' => 'leave', 'subject' => 'Leave', 'meta' => ['leave_type_id' => $this->leaveType('ANNUAL')->id, 'start_date' => '2027-03-08', 'end_date' => '2027-03-09']]);
        $this->flow()->send($doc, $this->staffA, $this->staffA, $this->dirA);
        $this->actingAs($this->dirA)->post(route('documents.grant-leave', $doc), [
            'leave_type_id' => $this->leaveType('ANNUAL')->id, 'start_date' => '2027-03-08', 'end_date' => '2027-03-09', 'signing_secret' => 'Password123',
        ])->assertForbidden();
    }

    public function test_hr_records_and_cancels_leave_directly(): void
    {
        $record = $this->record($this->staffB);
        $this->actingAs($this->hr)->post(route('hr.staff.leave.store', $record), [
            'leave_type_id' => $this->leaveType('CASUAL')->id, 'start_date' => '2027-03-01', 'end_date' => '2027-03-03',
        ])->assertSessionHasNoErrors();
        $leave = LeaveRecord::firstOrFail();
        $this->assertSame(4, $record->leaveBalance($this->leaveType('CASUAL')));

        $this->actingAs($this->hr)->post(route('hr.leave.cancel', $leave), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->hr)->post(route('hr.leave.cancel', $leave), ['reason' => 'Recalled to duty'])->assertSessionHasNoErrors();
        $this->assertSame(7, $record->leaveBalance($this->leaveType('CASUAL')));
        $this->actingAs($this->dirB)->post(route('hr.staff.leave.store', $record), [
            'leave_type_id' => $this->leaveType('CASUAL')->id, 'start_date' => '2027-03-01', 'end_date' => '2027-03-03',
        ])->assertForbidden();
    }

    public function test_hr_request_needs_a_kind_and_reaches_hr(): void
    {
        $base = ['intent' => 'send', 'type' => 'hr_request', 'subject' => 'Correct my date of birth', 'body' => '<div>Please correct it.</div>',
            'urgency' => 'normal', 'addressed_to_id' => $this->hr->id];
        $this->actingAs($this->staffA)->post(route('documents.store'), $base)->assertSessionHasErrors('meta.request_kind');
        $this->actingAs($this->staffA)->post(route('documents.store'), $base + ['meta' => ['request_kind' => 'record_update']])->assertSessionHasNoErrors();

        $doc = Document::latest('id')->first();
        $this->assertSame($this->hr->id, $doc->current_holder_id);
        $this->assertStringContainsString('/HRQ/', $doc->reference);
        $this->actingAs($this->hr)->get(route('hr.dashboard'))->assertSee('Correct my date of birth');
        $this->actingAs($this->staffA)->get(route('hr.my-record'))->assertSee('Correct my date of birth');
    }

    public function test_compose_form_offers_leave_types_for_the_applicant(): void
    {
        $this->record($this->staffA)->update(['gender' => 'female']);
        $this->actingAs($this->staffA)->get(route('documents.create', ['type' => 'leave']))->assertOk()
            ->assertSee('Maternity leave')->assertDontSee('Paternity leave');
    }
}
