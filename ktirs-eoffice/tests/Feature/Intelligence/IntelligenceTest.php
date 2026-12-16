<?php

namespace Tests\Feature\Intelligence;

use App\Enums\Rank;
use App\Models\Attachment;
use App\Models\Delegation;
use App\Models\Directorate;
use App\Models\IntelCase;
use App\Models\IntelEscalation;
use App\Models\IntelEvidence;
use App\Models\IntelHistory;
use App\Models\IntelTip;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Intelligence & Investigation: cases seen only by the EC, the lead, the people named and (by marking) the head
 * and officers; never by delegation or by the member of staff a case is about. Information from staff with the
 * name kept back; evidence with its chain of custody; reports, findings, escalations; the brief; reminders.
 */
class IntelligenceTest extends DocumentTestCase
{
    private Directorate $iiu;

    private User $head;

    private User $officer;

    private User $officer2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        Notification::fake();
        config(['eoffice.intelligence_department' => 'IIU']);
        $this->iiu = Directorate::factory()->create(['name' => 'Intelligence & Investigation', 'abbreviation' => 'IIU']);
        $this->head = $this->userOfRank(Rank::Director, ['name' => 'Head of Intelligence', 'directorate_id' => $this->iiu->id]);
        $this->iiu->update(['head_user_id' => $this->head->id]);
        $this->officer = $this->userOfRank(Rank::Staff, ['name' => 'Officer One', 'directorate_id' => $this->iiu->id])->assignRole(Roles::INTEL_OFFICER);
        $this->officer2 = $this->userOfRank(Rank::Staff, ['name' => 'Officer Two', 'directorate_id' => $this->iiu->id])->assignRole(Roles::INTEL_OFFICER);
    }

    private function open(User $by, array $overrides = []): IntelCase
    {
        $this->actingAs($by)->post(route('intelligence.cases.store'), array_merge([
            'kind' => 'tax_evasion', 'title' => 'Station under-declaring sales', 'summary' => 'Sales far above returns.', 'classification' => 'confidential',
            'subject_org' => 'Sample Petroleum', 'risk' => 'high', 'urgency' => 'normal', 'lead_id' => $this->officer->id,
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return IntelCase::latest('id')->first();
    }

    public function test_who_sees_a_case_by_marking(): void
    {
        $case = $this->open($this->head);
        $this->assertStringStartsWith('KTIRS/IIU/INT/2026/', $case->number);
        $this->assertSame('open', $case->status->value);
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => ! str_contains($n->detail, 'Station') && str_contains($n->detail, $case->number));

        $show = route('intelligence.cases.show', $case);
        $this->actingAs($this->officer)->get($show)->assertOk()->assertSee('Station under-declaring sales');
        $this->actingAs($this->head)->get($show)->assertOk();
        $this->actingAs($this->ec)->get($show)->assertOk();
        $this->actingAs($this->officer2)->get($show)->assertForbidden(); // confidential: not every officer
        $this->actingAs($this->dirA)->get($show)->assertForbidden();
        $this->actingAs($this->staffA)->get(route('intelligence.cases.index'))->assertForbidden();

        // Restricted: every intelligence officer
        $case->update(['classification' => 'restricted']);
        $this->actingAs($this->officer2)->get($show)->assertOk();
        // Secret: not even the head unless named
        $case->update(['classification' => 'secret']);
        $this->actingAs($this->head)->get($show)->assertForbidden();
        $this->actingAs($this->officer2)->get($show)->assertForbidden();
        $this->actingAs($this->officer)->get($show)->assertOk();
        $this->actingAs($this->ec)->get($show)->assertOk();
        $this->actingAs($this->ec)->get(route('intelligence.cases.index'))->assertOk()->assertSee($case->number);
        $this->actingAs($this->head)->get(route('intelligence.cases.index'))->assertOk()->assertDontSee($case->number);

        // Only the EC or head marks a case secret; officers may open cases
        $this->actingAs($this->officer2)->post(route('intelligence.cases.store'), [
            'kind' => 'fraud', 'title' => 'X', 'summary' => 'Y', 'classification' => 'secret', 'risk' => 'low', 'urgency' => 'normal', 'lead_id' => $this->officer2->id,
        ])->assertSessionHasErrors('classification');
        $this->actingAs($this->staffA)->get(route('intelligence.cases.create'))->assertForbidden();
    }

    public function test_subject_delegate_and_auditor_never_see_it(): void
    {
        $this->staffA->assignRole(Roles::INTEL_OFFICER);
        $case = $this->open($this->head, ['subject_user_id' => $this->staffA->id, 'classification' => 'restricted']);
        $show = route('intelligence.cases.show', $case);
        // The subject is an intelligence officer but never sees a case about them, even if named
        $this->actingAs($this->staffA)->get($show)->assertForbidden();
        $this->actingAs($this->head)->post(route('intelligence.cases.grant', $case), ['user_id' => $this->staffA->id, 'level' => 'view', 'reason' => 'Mistake'])->assertSessionHasErrors('user_id');
        $this->actingAs($this->staffA)->get(route('intelligence.cases.index'))->assertOk()->assertDontSee($case->number);

        // Acting for the EC or the head gives nothing
        Delegation::create(['principal_id' => $this->ec->id, 'delegate_id' => $this->staffB->id, 'starts_on' => today(), 'is_active' => true]);
        Delegation::create(['principal_id' => $this->head->id, 'delegate_id' => $this->dirB->id, 'starts_on' => today(), 'is_active' => true]);
        $this->actingAs($this->staffB)->get($show)->assertForbidden();
        $this->actingAs($this->dirB)->get($show)->assertForbidden();
        $this->actingAs($this->dirB)->get(route('intelligence.cases.index'))->assertForbidden();

        // Auditors have no way in
        $auditor = $this->userOfRank(Rank::Staff, ['name' => 'Auditor', 'directorate_id' => $this->b->id])->assignRole(Roles::AUDITOR);
        $this->actingAs($auditor)->get($show)->assertForbidden();

        // Given access, a person reads it; taken away, they cannot
        $this->actingAs($this->head)->post(route('intelligence.cases.grant', $case), ['user_id' => $this->dirA->id, 'level' => 'view', 'reason' => 'Needs to know'])->assertSessionHasNoErrors();
        $this->actingAs($this->dirA)->get($show)->assertOk()->assertDontSee('Log evidence');
        $member = $case->activeMembers()->where('user_id', $this->dirA->id)->first();
        $this->actingAs($this->head)->delete(route('intelligence.cases.revoke', [$case, $member]))->assertRedirect();
        $this->actingAs($this->dirA)->get($show)->assertForbidden();
    }

    public function test_case_flow_evidence_custody_report_finding_and_brief(): void
    {
        $case = $this->open($this->head);
        $this->actingAs($this->officer2)->post(route('intelligence.cases.step', $case), ['step' => 'start'])->assertForbidden();
        $this->actingAs($this->officer)->post(route('intelligence.cases.step', $case), ['step' => 'start'])->assertRedirect();
        $this->assertSame('investigating', $case->fresh()->status->value);

        $this->post(route('intelligence.evidence.store', $case), ['kind' => 'physical', 'title' => 'Delivery notebook', 'collected_on' => '2026-12-04',
            'papers' => [UploadedFile::fake()->create('scan.pdf', 10, 'application/pdf')]])->assertRedirect();
        $ev = IntelEvidence::first();
        $this->assertSame('EV-01', $ev->number);
        $this->assertSame($this->officer->id, $ev->held_by);
        $file = Attachment::where('attachable_type', IntelEvidence::class)->first();
        $this->assertSame(Attachment::TEXT_UNSUPPORTED, $file->text_status); // never read into search
        $this->post(route('intelligence.evidence.custody', [$case, $ev]), ['action' => 'transferred'])->assertSessionHasErrors('to_user_id');
        $this->post(route('intelligence.evidence.custody', [$case, $ev]), ['action' => 'transferred', 'to_user_id' => $this->officer2->id])->assertRedirect();
        $this->assertSame($this->officer2->id, $ev->fresh()->held_by);
        $this->post(route('intelligence.evidence.custody', [$case, $ev]), ['action' => 'released', 'to_name' => 'Police, Katsina CID'])->assertRedirect();
        $this->assertSame('released', $ev->fresh()->status);
        $this->post(route('intelligence.evidence.custody', [$case, $ev]), ['action' => 'examined'])->assertSessionHasErrors('action');
        $this->get(route('intelligence.evidence.show', [$case, $ev]))->assertOk()->assertSee('Handed over')->assertSee('Police, Katsina CID');
        // Its file only through the case, and only for those who see the case
        $this->get(route('intelligence.cases.paper', [$case, $file]))->assertOk();
        $this->actingAs($this->officer2)->get(route('intelligence.cases.paper', [$case, $file]))->assertForbidden();
        $this->actingAs($this->officer)->get(route('attachments.show', $file))->assertForbidden(); // not a document's paper

        $this->post(route('intelligence.reports.store', $case), ['title' => 'Watch', 'report_on' => '2026-12-05', 'activity' => 'Watched.', 'observations' => 'Seven tankers.'])->assertRedirect();
        $report = $case->reports()->first();
        $this->post(route('intelligence.reports.review', [$case, $report]), ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($this->head)->post(route('intelligence.reports.review', [$case, $report]), ['decision' => 'return'])->assertSessionHasErrors('review_note');
        $this->post(route('intelligence.reports.review', [$case, $report]), ['decision' => 'accept'])->assertRedirect();
        $this->assertSame('accepted', $report->fresh()->status);

        $this->actingAs($this->officer)->post(route('intelligence.findings.store', $case), ['title' => 'Under-declared', 'description' => 'By four fifths.', 'severity' => 'high', 'evidence_ids' => [$ev->id]])->assertRedirect();
        $this->post(route('intelligence.findings.store', $case), ['title' => 'X', 'description' => 'Y', 'severity' => 'low', 'evidence_ids' => [99999]])->assertSessionHasErrors('evidence_ids');
        $finding = $case->findings()->first();
        $this->actingAs($this->head)->post(route('intelligence.findings.decide', [$case, $finding]), ['status' => 'substantiated'])->assertRedirect();

        $this->actingAs($this->officer)->post(route('intelligence.cases.step', $case), ['step' => 'review'])->assertSessionHasErrors('note');
        $this->post(route('intelligence.cases.step', $case), ['step' => 'review', 'note' => 'Established.'])->assertRedirect();
        $this->assertSame('review', $case->fresh()->status->value);
        Notification::assertSentTo($this->head, OfficeNotice::class, fn ($n) => $n->headline === 'Intelligence case for review');
        $this->post(route('intelligence.cases.step', $case), ['step' => 'close', 'outcome' => 'referred', 'note' => 'x'])->assertForbidden();
        $this->actingAs($this->head)->post(route('intelligence.cases.step', $case), ['step' => 'close', 'note' => 'Referred.'])->assertSessionHasErrors('outcome');
        $this->post(route('intelligence.cases.step', $case), ['step' => 'close', 'outcome' => 'referred', 'note' => 'Referred to Tax Audit.'])->assertRedirect();
        $case->refresh();
        $this->assertSame('closed', $case->status->value);
        $this->assertSame('referred', $case->outcome->value);
        // Closed: no more work added
        $this->actingAs($this->officer)->post(route('intelligence.cases.note', $case), ['body' => 'Late note'])->assertForbidden();

        // The brief: lead and managers; printing is logged
        $this->actingAs($this->officer)->get(route('intelligence.cases.brief', $case))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertTrue(IntelHistory::where('intel_case_id', $case->id)->where('action', 'printed')->exists());
        $this->actingAs($this->head)->post(route('intelligence.cases.grant', $case), ['user_id' => $this->dirA->id, 'level' => 'contribute', 'reason' => 'Help'])->assertRedirect();
        $this->actingAs($this->dirA)->get(route('intelligence.cases.brief', $case))->assertForbidden();

        // Opening the case is logged once an hour per person; only managers see who opened it
        $this->actingAs($this->dirA)->get(route('intelligence.cases.show', $case))->assertOk()->assertDontSee('Who has opened it');
        $this->get(route('intelligence.cases.show', $case))->assertOk();
        $this->assertSame(1, IntelHistory::where('intel_case_id', $case->id)->where('user_id', $this->dirA->id)->where('action', 'viewed')->count());
        $this->actingAs($this->head)->get(route('intelligence.cases.show', $case))->assertOk()->assertSee('Who has opened it')->assertSee('Director A');
    }

    public function test_information_with_name_kept_back_becomes_a_case(): void
    {
        $this->actingAs($this->staffA)->get(route('intelligence.tips.create'))->assertOk();
        $this->post(route('intelligence.tips.store'), ['subject' => 'Cash collector in the market', 'details' => 'A man collects cash.', 'hide_name' => '1'])->assertRedirect();
        $tip = IntelTip::first();
        $this->assertStringStartsWith('KTIRS/IIU/INF/2026/', $tip->number);
        Notification::assertSentTo($this->head, OfficeNotice::class, fn ($n) => ! str_contains($n->detail, 'Cash collector'));
        $this->get(route('intelligence.tips.show', $tip))->assertOk();
        $this->actingAs($this->staffA2)->get(route('intelligence.tips.show', $tip))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('intelligence.tips.show', $tip))->assertForbidden(); // not even the giver's Director
        $this->actingAs($this->officer)->get(route('intelligence.tips.show', $tip))->assertForbidden();
        $this->actingAs($this->head)->get(route('intelligence.tips.index'))->assertOk()->assertSee('Cash collector')->assertSee('Staff A');

        $this->get(route('intelligence.cases.create', ['tip' => $tip->id]))->assertOk()->assertSee('From information');
        $this->post(route('intelligence.cases.store'), ['tip_id' => $tip->id, 'kind' => 'fraud', 'title' => 'Fake collector', 'summary' => 'A man collects cash.',
            'classification' => 'confidential', 'risk' => 'high', 'urgency' => 'urgent', 'lead_id' => $this->officer->id])->assertRedirect();
        $case = IntelCase::first();
        $this->assertSame('case_opened', $tip->fresh()->status);
        $this->assertSame($tip->id, $case->tip_id);
        // The lead sees the information but not the name
        $this->actingAs($this->officer)->get(route('intelligence.cases.show', $case))->assertOk()->assertSee('given by A member of staff (name withheld)')->assertDontSee('given by Staff A');
        // The giver sees it was dealt with, not the case
        $this->actingAs($this->staffA)->get(route('intelligence.tips.show', $tip))->assertOk()->assertSee('Dealt with')->assertDontSee($case->number);
        $this->get(route('intelligence.cases.show', $case))->assertForbidden();
        // Information is dealt with only once
        $this->actingAs($this->head)->post(route('intelligence.tips.file', $tip), ['note' => 'No'])->assertSessionHasErrors('tip');
    }

    public function test_escalation_gives_read_access_and_is_answered(): void
    {
        $case = $this->open($this->head);
        $this->actingAs($this->officer)->post(route('intelligence.cases.step', $case), ['step' => 'start']);
        // Officers escalate to staff only; outside bodies are for the head or EC
        $this->post(route('intelligence.escalations.store', $case), ['to' => 'body', 'to_body' => 'EFCC', 'reason' => 'x'])->assertForbidden();
        $this->post(route('intelligence.escalations.store', $case), ['to' => 'staff', 'to_user_id' => $this->dirB->id, 'reason' => 'Please act on the station.'])->assertRedirect();
        $e = IntelEscalation::first();
        Notification::assertSentTo($this->dirB, OfficeNotice::class, fn ($n) => $n->headline === 'Intelligence case escalated to you');
        $this->actingAs($this->dirB)->get(route('intelligence.cases.index'))->assertOk()->assertSee('Escalated to you');
        $this->get(route('intelligence.cases.show', $case))->assertOk()->assertSee('Acknowledge')->assertDontSee('Log evidence');
        $this->post(route('intelligence.escalations.answer', [$case, $e]), ['step' => 'acknowledge'])->assertRedirect();
        $this->post(route('intelligence.escalations.answer', [$case, $e]), ['step' => 'action'])->assertSessionHasErrors('response');
        $this->post(route('intelligence.escalations.answer', [$case, $e]), ['step' => 'action', 'response' => 'Audit started.'])->assertRedirect();
        $this->assertSame('actioned', $e->fresh()->status);
        $this->actingAs($this->staffB)->post(route('intelligence.escalations.answer', [$case, $e]), ['step' => 'acknowledge'])->assertForbidden();

        $this->actingAs($this->head)->post(route('intelligence.escalations.store', $case), ['to' => 'body', 'to_body' => 'EFCC', 'reason' => 'Referred.', 'reference' => 'KTIRS/IIU/1'])->assertRedirect();
        $this->assertSame('EFCC', IntelEscalation::latest('id')->first()->to_body);
        $this->get(route('intelligence.report'))->assertOk()->assertSee('EFCC');
        $this->actingAs($this->officer)->get(route('intelligence.report'))->assertForbidden();
    }

    public function test_reminders_carry_numbers_only(): void
    {
        $case = $this->open($this->head, ['target_on' => '2026-12-09']);
        $this->actingAs($this->staffA)->post(route('intelligence.tips.store'), ['subject' => 'Secret matter', 'details' => 'Details.']);
        $this->actingAs($this->officer)->post(route('intelligence.escalations.store', $case), ['to' => 'staff', 'to_user_id' => $this->dirB->id, 'reason' => 'Act.']);
        Notification::fake();
        $this->travelTo('2026-12-16 08:47'); // past the target date and every period
        $this->artisan('intel:reminders')->assertSuccessful();
        Notification::assertSentTo($this->head, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'information') && ! str_contains($n->detail, 'Secret matter'));
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => $n->headline === 'Intelligence case past its target date' && ! str_contains($n->detail, 'Station'));
        Notification::assertSentTo($this->dirB, OfficeNotice::class, fn ($n) => $n->headline === 'Escalation waiting for you');
        Notification::assertNotSentTo($this->ec, OfficeNotice::class);
        // Not again the same week
        Notification::fake();
        $this->travelTo('2026-12-17 08:47');
        $this->artisan('intel:reminders')->assertSuccessful();
        Notification::assertNotSentTo($this->officer, OfficeNotice::class);
    }
}
