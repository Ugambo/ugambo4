<?php

namespace Tests\Feature\TaxpayerService;

use App\Enums\CaseStatus;
use App\Enums\Rank;
use App\Enums\RegistrationStatus;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\OutreachEvent;
use App\Models\RevenueCentre;
use App\Models\ServiceCase;
use App\Models\Taxpayer;
use App\Models\TinRegistration;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Directorate A stands in for Taxpayer Service (its Director is the manager; Staff A is an officer at
 * the desk at headquarters). Directorate B runs an area office ("ARO-T") with a front desk officer
 * and a Controller. A third directorate keeps taxpayers at its office ("PIT") with a tax officer.
 * Staff A2 has no role: cases can be referred to them.
 */
class TaxpayerServiceTest extends DocumentTestCase
{
    private User $officer;

    private User $deskOfficer;

    private User $controller;

    private User $taxOfficer;

    private RevenueCentre $area;

    private RevenueCentre $taxOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        config(['eoffice.taxpayer_service_department' => 'DIRA']);
        $unit = Department::factory()->create(['directorate_id' => $this->b->id, 'name' => 'Test Area Office', 'abbreviation' => 'ARO-T']);
        $this->area = RevenueCentre::create(['code' => 'ARO-T', 'name' => 'Test Area Revenue Office', 'directorate_id' => $this->b->id, 'department_id' => $unit->id, 'is_active' => true]);
        $this->controller = $this->userOfRank(Rank::HeadOfDepartment, ['name' => 'Area Controller', 'directorate_id' => $this->b->id, 'department_id' => $unit->id]);
        $unit->update(['head_user_id' => $this->controller->id]);
        $this->deskOfficer = $this->userOfRank(Rank::Staff, ['name' => 'Front Desk', 'directorate_id' => $this->b->id, 'department_id' => $unit->id])->assignRole(Roles::TAXPAYER_SERVICE_OFFICER);
        $this->officer = $this->staffA->assignRole(Roles::TAXPAYER_SERVICE_OFFICER);
        $pit = Directorate::factory()->create(['name' => 'Personal Income Tax', 'abbreviation' => 'PIT', 'supervising_ed_id' => $this->ed->id]);
        $this->taxOffice = RevenueCentre::create(['code' => 'PIT', 'name' => 'Personal Income Tax (HQ)', 'directorate_id' => $pit->id, 'is_active' => true]);
        $this->taxOfficer = $this->userOfRank(Rank::Staff, ['name' => 'Tax Officer', 'directorate_id' => $pit->id])->assignRole(Roles::TAX_OFFICER);
    }

    private function casePayload(array $overrides = []): array
    {
        return array_merge([
            'revenue_centre_id' => '', 'received_at' => '2026-12-07 08:30', 'channel' => 'walk_in', 'category' => 'enquiry', 'contact_name' => 'Sample Caller',
            'contact_phone' => '08000009999', 'subject' => 'How do I pay?', 'details' => 'Asked where to pay development levy.',
        ], $overrides);
    }

    public function test_a_case_is_opened_referred_resolved_rated_and_reopened(): void
    {
        Notification::fake();
        $taxpayer = Taxpayer::create(['tin' => 'KT-555', 'name' => 'Sample Traders Ltd', 'type' => 'business', 'revenue_centre_id' => $this->taxOffice->id, 'created_by' => $this->taxOfficer->id]);

        $this->actingAs($this->officer)->post(route('taxpayer-service.cases.store'), $this->casePayload([
            'category' => 'complaint', 'tin' => 'kt-555', 'contact_name' => '', 'assigned_to' => $this->staffA2->id, 'subject' => 'No reply to our letters',
        ]))->assertSessionHasErrors('contact_name');
        $this->actingAs($this->officer)->post(route('taxpayer-service.cases.store'), $this->casePayload([
            'category' => 'complaint', 'tin' => 'kt-555', 'contact_name' => 'Accountant of Sample Traders', 'assigned_to' => $this->staffA2->id, 'subject' => 'No reply to our letters',
        ]))->assertRedirect();
        $case = ServiceCase::sole();
        $this->assertStringStartsWith('KTIRS/DIRA/CAS/2026/', $case->number);
        $this->assertSame($taxpayer->id, $case->taxpayer_id);
        $this->assertSame('KT-555', $case->tin);
        $this->assertNull($case->revenue_centre_id);
        $this->assertSame('2026-12-10', $case->due_on->toDateString()); // complaints: 3 working days
        Notification::assertSentTo($this->staffA2, OfficeNotice::class);
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Complaint received'));

        // The person it is referred to sees and works on it, though they have no role; others do not
        $this->actingAs($this->staffA2)->get(route('taxpayer-service.cases.index'))->assertOk()->assertSee($case->number);
        $this->actingAs($this->staffA2)->get(route('taxpayer-service.cases.show', $case))->assertOk()->assertSee('Mark resolved');
        $this->actingAs($this->staffB)->get(route('taxpayer-service.cases.show', $case))->assertForbidden();
        $this->actingAs($this->staffB)->get(route('taxpayer-service.cases.index'))->assertForbidden();
        $this->actingAs($this->deskOfficer)->get(route('taxpayer-service.cases.show', $case))->assertForbidden();
        $this->actingAs($this->ed)->get(route('taxpayer-service.cases.show', $case))->assertOk();

        $this->actingAs($this->staffA2)->post(route('taxpayer-service.cases.note', $case), ['kind' => 'reply', 'body' => 'Called them; the reply is being drafted.'])->assertRedirect();
        $this->assertSame(CaseStatus::InProgress, $case->fresh()->status);
        $this->actingAs($this->staffA2)->post(route('taxpayer-service.cases.close', $case), ['satisfaction' => 5])->assertForbidden();
        $this->actingAs($this->staffA2)->post(route('taxpayer-service.cases.resolve', $case), ['resolution' => 'Letter sent with the PAYE credit confirmed.'])->assertRedirect();
        $case->refresh();
        $this->assertSame(CaseStatus::Resolved, $case->status);
        $this->assertTrue($case->resolvedOnTime());
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Taxpayer case resolved'));

        // The desk closes it with the rating; a closed case is reopened with a new due date
        $this->actingAs($this->officer)->post(route('taxpayer-service.cases.close', $case), ['satisfaction' => 4, 'feedback' => 'Good'])->assertRedirect();
        $this->assertSame(CaseStatus::Closed, $case->fresh()->status);
        $this->assertSame(4, $case->fresh()->satisfaction);
        $this->actingAs($this->staffA2)->post(route('taxpayer-service.cases.note', $case), ['kind' => 'note', 'body' => 'More'])->assertSessionHasErrors('body');
        $this->travelTo('2026-12-14 09:00');
        $this->actingAs($this->officer)->post(route('taxpayer-service.cases.reopen', $case), ['reason' => 'They wrote again.'])->assertRedirect();
        $case->refresh();
        $this->assertSame(CaseStatus::InProgress, $case->status);
        $this->assertNull($case->satisfaction);
        $this->assertSame('2026-12-17', $case->due_on->toDateString());
        $this->assertSame(5, $case->notes()->count());

        $this->actingAs($this->officer)->get(route('taxpayer-service.cases.slip', $case))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_area_desks_work_at_their_office_and_overdue_cases_are_reminded(): void
    {
        // Answered at the counter: resolved at once
        $this->actingAs($this->deskOfficer)->post(route('taxpayer-service.cases.store'), $this->casePayload([
            'revenue_centre_id' => $this->area->id, 'resolved_now' => 1, 'resolution' => 'Explained.',
        ]))->assertRedirect();
        $answered = ServiceCase::sole();
        $this->assertSame(CaseStatus::Resolved, $answered->status);

        // The area desk cannot record at headquarters; the HQ desk records anywhere
        $this->actingAs($this->deskOfficer)->post(route('taxpayer-service.cases.store'), $this->casePayload())->assertForbidden();
        $this->actingAs($this->officer)->post(route('taxpayer-service.cases.store'), $this->casePayload(['revenue_centre_id' => $this->area->id, 'urgent' => 1, 'subject' => 'Urgent one']))->assertRedirect();
        $urgent = ServiceCase::where('subject', 'Urgent one')->sole();
        $this->assertSame('2026-12-08', $urgent->due_on->toDateString());
        $this->actingAs($this->officer)->post(route('taxpayer-service.cases.store'), $this->casePayload(['subject' => 'At headquarters']))->assertRedirect();
        $hqCase = ServiceCase::where('subject', 'At headquarters')->sole();
        $this->assertSame('2026-12-14', $hqCase->due_on->toDateString());

        // The Controller sees the area office's cases, not headquarters'
        $this->actingAs($this->controller)->get(route('taxpayer-service.cases.index', ['status' => 'all']))->assertOk()->assertSee('Urgent one')->assertDontSee('At headquarters');
        $this->actingAs($this->controller)->get(route('taxpayer-service.cases.show', $hqCase))->assertForbidden();
        $this->actingAs($this->deskOfficer)->get(route('taxpayer-service.cases.show', $urgent))->assertOk()->assertSee('Mark resolved');

        Notification::fake();
        $this->travelTo('2026-12-09 07:00');
        $this->artisan('taxpayerservice:reminders')->assertSuccessful();
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => str_contains($n->detail, $urgent->number));
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'past their due date'));
        Notification::assertNotSentTo($this->deskOfficer, OfficeNotice::class);
        $this->actingAs($this->officer)->get(route('taxpayer-service.cases.index', ['status' => 'overdue']))->assertOk()->assertSee('Urgent one')->assertDontSee('At headquarters');
    }

    public function test_a_tin_request_is_checked_sent_and_adds_the_taxpayer_to_the_register(): void
    {
        Notification::fake();
        Taxpayer::create(['tin' => 'KT-1', 'name' => 'Existing Grains Ltd', 'type' => 'business', 'rc_number' => 'RC-1', 'phone' => '0801', 'revenue_centre_id' => $this->taxOffice->id, 'created_by' => $this->taxOfficer->id]);
        $payload = [
            'revenue_centre_id' => '', 'received_on' => '2026-12-07', 'type' => 'business', 'name' => 'New Foods Ltd', 'rc_number' => 'rc-2', 'phone' => '0802',
            'address' => 'Kofar Kaura, Katsina', 'tax_office_id' => $this->taxOffice->id,
        ];
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.store'), ['rc_number' => 'RC-1'] + $payload)->assertSessionHasErrors('rc_number');
        $this->actingAs($this->deskOfficer)->post(route('taxpayer-service.registrations.store'), $payload)->assertForbidden();
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.store'), $payload)->assertRedirect();
        $reg = TinRegistration::sole();
        $this->assertSame('RC-2', $reg->rc_number);
        $this->assertStringStartsWith('KTIRS/DIRA/REG/2026/', $reg->number);

        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.submit', $reg))->assertSessionHasErrors('checks');
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.checks', $reg), ['checks' => ['form' => 1, 'identity' => 1]])->assertRedirect();
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.query', $reg), ['query_note' => 'Bring the CAC certificate.'])->assertRedirect();
        $this->assertSame(RegistrationStatus::Query, $reg->fresh()->status);
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.checks', $reg), ['checks' => array_fill_keys(array_keys(TinRegistration::CHECKS), 1)])->assertRedirect();
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.submit', $reg))->assertRedirect();
        $this->assertSame(RegistrationStatus::Submitted, $reg->fresh()->status);

        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.issue', $reg), ['tin' => 'KT-1', 'issued_on' => '2026-12-07'])->assertSessionHasErrors('tin');
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.issue', $reg), ['tin' => 'kt-2', 'issued_on' => '2026-12-07'])->assertRedirect();
        $reg->refresh();
        $this->assertSame(RegistrationStatus::Issued, $reg->status);
        $taxpayer = Taxpayer::where('tin', 'KT-2')->sole();
        $this->assertSame($taxpayer->id, $reg->taxpayer_id);
        $this->assertSame($this->taxOffice->id, $taxpayer->revenue_centre_id);
        $this->assertSame('RC-2', $taxpayer->rc_number);
        Notification::assertSentTo($this->taxOfficer, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'New taxpayer registered'));

        $this->actingAs($this->officer)->get(route('taxpayer-service.registrations.notice', $reg))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->officer)->get(route('taxpayer-service.registrations.slip', $reg))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->deskOfficer)->get(route('taxpayer-service.registrations.show', $reg))->assertForbidden();

        // A request that looks like a taxpayer already registered is flagged, and rejected
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.store'), ['name' => 'Existing Grains (branch)', 'rc_number' => '', 'phone' => '0801', 'type' => 'business'] + $payload)->assertRedirect();
        $dup = TinRegistration::where('name', 'Existing Grains (branch)')->sole();
        $this->actingAs($this->officer)->get(route('taxpayer-service.registrations.show', $dup))->assertOk()->assertSee('Already on the register?')->assertSee('Existing Grains Ltd (KT-1)');
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.reject', $dup), ['rejection_reason' => 'Already registered as KT-1.'])->assertRedirect();
        $this->assertSame(RegistrationStatus::Rejected, $dup->fresh()->status);
    }

    public function test_a_registration_already_done_on_tms_is_recorded_with_its_tin_and_papers(): void
    {
        Storage::fake('local');
        Notification::fake();
        $payload = [
            'revenue_centre_id' => '', 'received_on' => '2026-12-07', 'type' => 'individual', 'name' => 'Musa Lawal', 'phone' => '0803',
            'address' => 'Kofar Marusa, Katsina', 'tax_office_id' => $this->taxOffice->id, 'done_on_tms' => '1',
        ];
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.store'), $payload)->assertSessionHasErrors(['tin', 'registered_on']);
        $this->assertSame(0, TinRegistration::count());

        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.store'), $payload + [
            'tin' => 'KT-9', 'registered_on' => '2026-12-07', 'papers' => [UploadedFile::fake()->create('tms-printout.pdf', 40, 'application/pdf')],
        ])->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'added to the register'));
        $reg = TinRegistration::sole();
        $this->assertSame(RegistrationStatus::Issued, $reg->status);
        $this->assertSame('KT-9', $reg->tin);
        $this->assertSame($reg->taxpayer_id, Taxpayer::where('tin', 'KT-9')->value('id'));
        $paper = $reg->attachments()->sole();
        $this->assertSame('tms-printout.pdf', $paper->original_name);

        // More papers can be added later, and are downloaded only by those who see the office
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.papers', $reg), ['papers' => [UploadedFile::fake()->create('id-card.pdf', 20, 'application/pdf')]])->assertRedirect();
        $this->assertSame(2, $reg->attachments()->count());
        $this->actingAs($this->deskOfficer)->post(route('taxpayer-service.registrations.papers', $reg), ['papers' => [UploadedFile::fake()->create('x.pdf', 20, 'application/pdf')]])->assertForbidden();
        $this->actingAs($this->officer)->get(route('taxpayer-service.registrations.attachment', [$reg, $paper]))->assertOk()->assertDownload('tms-printout.pdf');
        $this->actingAs($this->deskOfficer)->get(route('taxpayer-service.registrations.attachment', [$reg, $paper]))->assertForbidden();
        $this->actingAs($this->officer)->get(route('taxpayer-service.registrations.show', $reg))->assertOk()->assertSee('Registered on TMS')->assertSee('tms-printout.pdf');

        // Without the box ticked, the record starts at the desk and the TIN is not asked for
        $this->actingAs($this->officer)->post(route('taxpayer-service.registrations.store'), ['done_on_tms' => '0', 'name' => 'Amina Lawal', 'phone' => '0804', 'tin' => ''] + $payload)->assertRedirect();
        $this->assertSame(RegistrationStatus::Received, TinRegistration::where('name', 'Amina Lawal')->value('status'));
    }

    public function test_outreach_is_recorded_by_the_desk_and_reports_are_scoped(): void
    {
        $this->actingAs($this->deskOfficer)->post(route('taxpayer-service.outreach.store'), [
            'title' => 'Market visit', 'kind' => 'market', 'held_on' => '2026-12-05', 'place' => 'Central Market', 'audience' => 'Traders', 'attendance' => 120, 'revenue_centre_id' => $this->area->id,
        ])->assertRedirect();
        $this->actingAs($this->deskOfficer)->post(route('taxpayer-service.outreach.store'), [
            'title' => 'Radio', 'kind' => 'broadcast', 'held_on' => '2026-12-05', 'place' => 'FM', 'revenue_centre_id' => '',
        ])->assertSessionHasErrors('revenue_centre_id');
        $this->actingAs($this->officer)->post(route('taxpayer-service.outreach.store'), [
            'title' => 'Radio programme', 'kind' => 'broadcast', 'held_on' => '2026-12-12', 'place' => 'FM', 'revenue_centre_id' => '',
        ])->assertSessionHasErrors('held_on');
        $this->actingAs($this->officer)->post(route('taxpayer-service.outreach.store'), [
            'title' => 'Radio programme', 'kind' => 'broadcast', 'held_on' => '2026-12-06', 'place' => 'FM', 'attendance' => 5000, 'revenue_centre_id' => '',
        ])->assertRedirect();
        $radio = OutreachEvent::where('title', 'Radio programme')->sole();
        $this->actingAs($this->deskOfficer)->get(route('taxpayer-service.outreach.edit', $radio))->assertForbidden();
        $this->actingAs($this->deskOfficer)->get(route('taxpayer-service.outreach.index'))->assertOk()->assertSee('Market visit')->assertDontSee('Radio programme');
        $this->actingAs($this->officer)->delete(route('taxpayer-service.outreach.destroy', $radio))->assertForbidden();
        $this->actingAs($this->dirA)->delete(route('taxpayer-service.outreach.destroy', $radio))->assertRedirect();
        $this->assertModelMissing($radio);

        $this->actingAs($this->officer)->post(route('taxpayer-service.cases.store'), $this->casePayload(['category' => 'complaint']))->assertRedirect();
        foreach (['cases', 'complaints', 'registrations', 'outreach'] as $report) {
            $this->actingAs($this->officer)->get(route('taxpayer-service.reports', ['report' => $report, 'from' => '2026-12-01']))->assertOk();
        }
        $this->actingAs($this->officer)->get(route('taxpayer-service.reports', ['report' => 'complaints', 'from' => '2026-12-01', 'office' => 'hq']))->assertOk()->assertSee('Sample Caller');
        $this->actingAs($this->officer)->get(route('taxpayer-service.reports', ['report' => 'outreach', 'from' => '2026-12-01', 'export' => 'csv']))->assertOk();
        $this->actingAs($this->controller)->get(route('taxpayer-service.reports', ['report' => 'complaints', 'from' => '2026-12-01']))->assertOk()->assertDontSee('Sample Caller');
        $this->actingAs($this->controller)->get(route('taxpayer-service.reports', ['report' => 'complaints', 'office' => 'hq']))->assertForbidden();
        $this->actingAs($this->staffA2)->get(route('taxpayer-service.reports'))->assertForbidden();
        $this->actingAs($this->officer)->get(route('dashboard'))->assertOk()->assertSee('Taxpayer service');
    }
}
