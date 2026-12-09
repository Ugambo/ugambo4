<?php

namespace Tests\Feature\InternalAudit;

use App\Enums\AuditQueryStatus;
use App\Enums\DocumentType;
use App\Enums\EngagementStatus;
use App\Enums\FindingStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProgrammeStatus;
use App\Enums\Rank;
use App\Models\AuditEngagement;
use App\Models\AuditProgramme;
use App\Models\AuditQuery;
use App\Models\BudgetLine;
use App\Models\Directorate;
use App\Models\InternalAuditFinding;
use App\Models\Setting;
use App\Models\User;
use App\Models\VoucherAuditCheck;
use App\Notifications\OfficeNotice;
use App\Services\Finance\BudgetService;
use App\Services\Finance\PaymentService;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * A third unit, IAU, stands in for Internal Audit: its head manages the audits, and two internal
 * auditors carry them out. Directorate A is audited: Director A is its head, Staff A an officer.
 */
class InternalAuditTest extends DocumentTestCase
{
    private Directorate $iau;

    private User $head;

    private User $auditor;

    private User $auditor2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        config(['eoffice.internal_audit_department' => 'IAU']);
        $this->iau = Directorate::factory()->create(['name' => 'Internal Audit', 'abbreviation' => 'IAU']);
        $this->head = $this->userOfRank(Rank::Director, ['name' => 'Head of Audit', 'directorate_id' => $this->iau->id]);
        $this->iau->update(['head_user_id' => $this->head->id]);
        $this->auditor = $this->userOfRank(Rank::Staff, ['name' => 'Auditor One', 'directorate_id' => $this->iau->id])->assignRole(Roles::AUDITOR);
        $this->auditor2 = $this->userOfRank(Rank::Staff, ['name' => 'Auditor Two', 'directorate_id' => $this->iau->id])->assignRole(Roles::AUDITOR);
    }

    private function engagement(array $overrides = []): AuditEngagement
    {
        $this->actingAs($this->head)->post(route('internal-audit.engagements.store'), array_merge([
            'kind' => 'regular', 'title' => 'Audit of imprest', 'directorate_id' => $this->a->id, 'quarter' => 4,
            'starts_on' => '2026-12-07', 'ends_on' => '2026-12-18', 'objectives' => 'Check advances and their retirement.', 'lead_id' => $this->auditor->id,
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return AuditEngagement::latest('id')->first();
    }

    private function started(): AuditEngagement
    {
        $e = $this->engagement();
        $this->actingAs($this->auditor)->post(route('internal-audit.engagements.start', $e))->assertSessionHasNoErrors();

        return $e->fresh();
    }

    private function query(AuditEngagement $e, array $overrides = []): AuditQuery
    {
        $this->actingAs($this->auditor)->post(route('internal-audit.queries.store'), array_merge([
            'audit_engagement_id' => $e->id, 'directorate_id' => $this->a->id, 'subject' => 'Advances not retired', 'details' => 'Explain the 7 advances not retired.',
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return AuditQuery::latest('id')->first();
    }

    private function finding(AuditEngagement $e, array $overrides = []): InternalAuditFinding
    {
        $this->actingAs($this->auditor)->post(route('internal-audit.findings.store'), array_merge([
            'audit_engagement_id' => $e->id, 'directorate_id' => $this->a->id, 'title' => 'Advances retired late', 'risk' => 'high',
            'observation' => '7 of 25 retired late.', 'recommendation' => 'Recover from salary.', 'amount_involved' => '1185000',
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return InternalAuditFinding::latest('id')->first();
    }

    public function test_the_programme_is_drafted_by_internal_audit_and_approved_by_the_ec(): void
    {
        Notification::fake();
        $this->actingAs($this->auditor)->post(route('internal-audit.programmes.store'), ['year' => 2027, 'title' => 'Programme 2027'])->assertForbidden();
        $this->actingAs($this->head)->post(route('internal-audit.programmes.store'), ['year' => 2027, 'title' => 'Programme 2027'])->assertSessionHasNoErrors();
        $programme = AuditProgramme::first();

        // Nothing to submit yet; Internal Audit does not audit itself; the dates fall in the programme's year
        $this->post(route('internal-audit.programmes.submit', $programme))->assertSessionHasErrors('programme');
        $this->post(route('internal-audit.engagements.store'), ['audit_programme_id' => $programme->id, 'kind' => 'regular', 'title' => 'Self', 'directorate_id' => $this->iau->id, 'objectives' => 'x'])
            ->assertSessionHasErrors('directorate_id');
        $this->post(route('internal-audit.engagements.store'), ['audit_programme_id' => $programme->id, 'kind' => 'regular', 'title' => 'Early', 'directorate_id' => $this->a->id, 'objectives' => 'x', 'starts_on' => '2026-12-20'])
            ->assertSessionHasErrors('starts_on');
        $this->post(route('internal-audit.engagements.store'), ['audit_programme_id' => $programme->id, 'kind' => 'regular', 'title' => 'Lead not an auditor', 'directorate_id' => $this->a->id, 'objectives' => 'x', 'lead_id' => $this->staffA->id])
            ->assertSessionHasErrors('lead_id');
        $this->engagement(['audit_programme_id' => $programme->id, 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-26', 'quarter' => 1]);

        $this->post(route('internal-audit.programmes.submit', $programme))->assertSessionHasNoErrors();
        $this->assertSame(ProgrammeStatus::Submitted, $programme->fresh()->status);
        Notification::assertSentTo($this->ec, OfficeNotice::class);

        $this->actingAs($this->head)->post(route('internal-audit.programmes.decide', $programme), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->ec)->post(route('internal-audit.programmes.decide', $programme), ['decision' => 'return'])->assertSessionHasErrors('note');
        $this->actingAs($this->ec)->get(route('internal-audit.programmes.show', $programme))->assertOk()->assertSee('Approve');
        $this->post(route('internal-audit.programmes.decide', $programme), ['decision' => 'approve', 'note' => 'Go ahead.'])->assertSessionHasNoErrors();
        $this->assertSame(ProgrammeStatus::Approved, $programme->fresh()->status);
        $this->assertTrue($programme->fresh()->approver->is($this->ec));

        $this->actingAs($this->head)->get(route('internal-audit.programmes.pdf', $programme))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->dirA)->get(route('internal-audit.programmes.index'))->assertForbidden();
    }

    public function test_an_audit_runs_from_fieldwork_through_queries_and_findings_to_closing(): void
    {
        Notification::fake();
        $e = $this->engagement();
        $this->assertStringStartsWith('KTIRS/IAU/ENG/2026/', $e->number);
        // The unit audited sees the audit once fieldwork starts
        $this->actingAs($this->dirA)->get(route('internal-audit.engagements.show', $e))->assertForbidden();
        $this->actingAs($this->auditor2)->post(route('internal-audit.engagements.start', $e))->assertForbidden();
        $this->actingAs($this->auditor)->post(route('internal-audit.engagements.start', $e))->assertSessionHasNoErrors();
        Notification::assertSentTo($this->dirA, OfficeNotice::class);
        $this->actingAs($this->dirA)->get(route('internal-audit.engagements.show', $e))->assertOk()->assertSee('Audit of imprest');

        // A query goes to the head by default; the head replies; Audit queries again, then closes it
        $q = $this->query($e);
        $this->assertTrue($q->addressee->is($this->dirA));
        $this->assertSame('2026-12-21', $q->due_on->toDateString()); // 10 working days
        $this->actingAs($this->staffB)->get(route('internal-audit.queries.show', $q))->assertForbidden();
        $this->actingAs($this->staffA)->post(route('internal-audit.queries.reply', $q), ['reply' => 'Not mine'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('internal-audit.queries.reply', $q), ['reply' => 'Five retired since.'])->assertSessionHasNoErrors();
        $this->assertSame(AuditQueryStatus::Replied, $q->fresh()->status);
        Notification::assertSentTo($this->auditor, OfficeNotice::class);
        $this->actingAs($this->auditor)->post(route('internal-audit.queries.requery', $q), ['note' => 'And the other two?'])->assertSessionHasNoErrors();
        $this->assertSame(AuditQueryStatus::Issued, $q->fresh()->status);
        $this->actingAs($this->dirA)->post(route('internal-audit.queries.reply', $q), ['reply' => 'Being recovered from salary.'])->assertSessionHasNoErrors();
        $this->actingAs($this->auditor)->post(route('internal-audit.queries.close', $q), ['outcome' => 'unsatisfactory'])->assertSessionHasErrors('note');
        $this->post(route('internal-audit.queries.close', $q), ['outcome' => 'unsatisfactory', 'note' => 'Raised as a finding.'])->assertSessionHasNoErrors();
        $this->actingAs($this->dirA)->get(route('internal-audit.queries.pdf', $q))->assertOk()->assertHeader('content-type', 'application/pdf');

        // A finding: the head responds with an owner and a date; the owner reports it done; Audit verifies and closes it
        $f = $this->finding($e, ['audit_query_id' => $q->id]);
        $this->assertSame(FindingStatus::Open, $f->status);
        $this->assertSame('2026-12-21', $f->response_due_on->toDateString());
        Notification::assertSentTo($this->ed, OfficeNotice::class, fn ($n) => str_contains($n->toArray($this->ed)['headline'], 'finding')); // high risk: the ED is told
        $respond = ['management_response' => 'Accepted.', 'agreed_action' => 'Recover the two advances.', 'owner_id' => $this->staffA->id, 'target_on' => '2026-12-01'];
        $this->actingAs($this->staffA)->post(route('internal-audit.findings.respond', $f), $respond)->assertForbidden();
        $this->actingAs($this->dirA)->post(route('internal-audit.findings.respond', $f), $respond)->assertSessionHasErrors('target_on');
        $this->post(route('internal-audit.findings.respond', $f), ['target_on' => '2027-01-15'] + $respond)->assertSessionHasNoErrors();
        $this->assertSame(FindingStatus::Responded, $f->fresh()->status);

        $this->actingAs($this->auditor)->post(route('internal-audit.engagements.report', $e), ['report_summary' => 'Retirement is weak.'])->assertSessionHasNoErrors();
        $this->assertSame(EngagementStatus::Reported, $e->fresh()->status);
        $this->actingAs($this->dirA)->get(route('internal-audit.engagements.pdf', $e))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->head)->post(route('internal-audit.engagements.close', $e))->assertSessionHasErrors('closing_note');

        $this->actingAs($this->staffA)->post(route('internal-audit.findings.done', $f), ['note' => 'Recovered in December payroll.'])->assertSessionHasNoErrors();
        $this->assertSame(FindingStatus::Implemented, $f->fresh()->status);
        $this->actingAs($this->auditor)->post(route('internal-audit.findings.verify', $f), ['decision' => 'back', 'note' => 'Only one recovered.'])->assertSessionHasNoErrors();
        $this->assertSame(FindingStatus::Responded, $f->fresh()->status);
        $this->actingAs($this->staffA)->post(route('internal-audit.findings.done', $f), ['note' => 'Both recovered.'])->assertSessionHasNoErrors();
        $this->actingAs($this->auditor)->post(route('internal-audit.findings.verify', $f), ['decision' => 'close', 'note' => 'Checked the payroll.'])->assertSessionHasNoErrors();
        $this->assertSame(FindingStatus::Closed, $f->fresh()->status);

        $this->actingAs($this->auditor)->post(route('internal-audit.engagements.close', $e))->assertForbidden();
        $this->actingAs($this->head)->post(route('internal-audit.engagements.close', $e), ['closing_note' => 'Done.'])->assertSessionHasNoErrors();
        $this->assertSame(EngagementStatus::Closed, $e->fresh()->status);
        $this->actingAs($this->head)->get(route('internal-audit.engagements.show', $e))->assertOk()->assertSee('Advances retired late');
        $this->actingAs($this->dirA)->get(route('internal-audit.findings.show', $f))->assertOk()->assertSee('Recovered in December payroll.');
    }

    public function test_only_the_head_of_audit_refers_a_query_to_the_ec_and_accepts_a_risk(): void
    {
        $e = $this->started();
        $q = $this->query($e, ['addressed_to' => $this->staffA->id]);
        $this->assertTrue($q->addressee->is($this->staffA));
        // A query is not addressed to the EC; an unreplied query is closed only by a manager
        $this->actingAs($this->auditor)->post(route('internal-audit.queries.store'), ['directorate_id' => $this->a->id, 'addressed_to' => $this->ec->id, 'subject' => 'x', 'details' => 'y'])->assertSessionHasErrors('addressed_to');
        $this->post(route('internal-audit.queries.close', $q), ['outcome' => 'satisfactory'])->assertSessionHasErrors('outcome');

        $this->post(route('internal-audit.queries.escalate', $q), ['note' => 'No reply.'])->assertForbidden();
        $this->actingAs($this->ec)->post(route('internal-audit.queries.comment', $q), ['body' => 'Reply now.'])->assertForbidden();
        $this->actingAs($this->head)->post(route('internal-audit.queries.escalate', $q), ['note' => 'No reply.'])->assertSessionHasNoErrors();
        $this->assertSame(AuditQueryStatus::Escalated, $q->fresh()->status);
        $this->actingAs($this->ec)->get(route('internal-audit.queries.show', $q))->assertOk();
        $this->post(route('internal-audit.queries.comment', $q), ['body' => 'Reply by Friday.'])->assertSessionHasNoErrors();

        $f = $this->finding($e, ['risk' => 'low']);
        $this->actingAs($this->auditor)->post(route('internal-audit.findings.accept-risk', $f), ['note' => 'Accepted.'])->assertForbidden();
        $this->actingAs($this->head)->post(route('internal-audit.findings.accept-risk', $f), ['note' => 'The ED accepted the risk in writing.'])->assertSessionHasNoErrors();
        $this->assertSame(FindingStatus::RiskAccepted, $f->fresh()->status);
    }

    public function test_with_the_check_on_an_approved_voucher_waits_for_internal_audit_before_payment(): void
    {
        Notification::fake();
        Setting::put('internal_audit_voucher_check', '1');
        $accounts = $this->userOfRank(Rank::Staff, ['name' => 'Accounts Officer', 'directorate_id' => $this->b->id])->assignRole(Roles::ACCOUNTS);
        $line = BudgetLine::create(['code' => '22020301', 'name' => 'Printing', 'category' => 'overhead', 'directorate_id' => $this->a->id, 'is_active' => true]);
        app(BudgetService::class)->setAllocation($line, 2026, 1_000_000, $accounts);
        $voucher = $this->draft($this->staffA, ['type' => DocumentType::Voucher, 'subject' => 'Printing of notices', 'addressed_to_id' => $this->dirA->id,
            'meta' => ['payee_name' => 'Sample Printers', 'budget_line_id' => $line->id]]);
        $voucher->forceFill(['budget_line_id' => $line->id, 'total_amount' => 300_000])->save();
        $this->flow()->send($voucher, $this->staffA, $this->staffA, $this->dirA, 'For approval.');
        $this->flow()->approve($voucher->fresh(), $this->dirA, $this->dirA, 'Approved.');
        $voucher = $voucher->fresh();

        $check = VoucherAuditCheck::where('document_id', $voucher->id)->first();
        $this->assertSame('pending', $check->status);
        $this->assertSame(PaymentStatus::Awaiting, $voucher->pay_status);
        Notification::assertSentTo($this->auditor, OfficeNotice::class);
        Notification::assertNotSentTo($accounts, OfficeNotice::class);
        $payments = app(PaymentService::class);
        $this->assertFalse($payments->mayRecord($accounts, $voucher));
        $this->assertFalse($payments->queue()->contains('id', $voucher->id));
        $this->actingAs($this->staffA)->get(route('documents.show', $voucher))->assertSee('waiting for the check before payment');
        $this->actingAs($this->auditor)->get(route('internal-audit.vouchers.index'))->assertOk()->assertSee($voucher->reference);

        // Held on a query to the officer who raised it; passed only once the query is closed
        $this->post(route('internal-audit.vouchers.query', $check), ['subject' => 'No invoice', 'details' => 'Attach the invoice.'])->assertSessionHasNoErrors();
        $check->refresh();
        $this->assertSame('queried', $check->status);
        $this->assertTrue($check->auditQuery->addressee->is($this->staffA));
        $this->post(route('internal-audit.vouchers.pass', $check))->assertSessionHasErrors('note');
        $this->actingAs($this->staffA)->post(route('internal-audit.queries.reply', $check->auditQuery), ['reply' => 'Invoice attached.'])->assertSessionHasNoErrors();
        $this->actingAs($this->auditor)->post(route('internal-audit.queries.close', $check->auditQuery), ['outcome' => 'satisfactory'])->assertSessionHasNoErrors();
        $this->post(route('internal-audit.vouchers.pass', $check), ['note' => 'Invoice seen.'])->assertSessionHasNoErrors();

        $this->assertTrue($check->fresh()->isPassed());
        Notification::assertSentTo($accounts, OfficeNotice::class);
        $this->assertTrue($payments->mayRecord($accounts, $voucher->fresh()));
        $this->assertTrue($payments->queue()->contains('id', $voucher->id));
    }

    public function test_an_auditor_does_not_check_a_voucher_they_raised(): void
    {
        $voucher = $this->draft($this->auditor, ['type' => DocumentType::Voucher, 'subject' => 'Audit fees', 'addressed_to_id' => $this->head->id, 'meta' => ['payee_name' => 'X']]);
        $check = VoucherAuditCheck::create(['document_id' => $voucher->id, 'status' => 'pending']);
        $this->actingAs($this->auditor)->post(route('internal-audit.vouchers.pass', $check))->assertForbidden();
        $this->actingAs($this->auditor2)->post(route('internal-audit.vouchers.pass', $check))->assertSessionHasNoErrors();
    }

    public function test_reminders_reach_the_unit_for_overdue_replies_and_responses(): void
    {
        $e = $this->started();
        $q = $this->query($e, ['addressed_to' => $this->staffA->id]);
        $f = $this->finding($e);
        Notification::fake();
        $this->travelTo('2026-12-28 09:00'); // a Monday, past both dates

        $this->artisan('internal-audit:reminders')->assertSuccessful();
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => str_contains($n->toArray($this->staffA)['subject'], $q->number));
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->toArray($this->dirA)['subject'], $f->number));
        Notification::assertSentTo($this->head, OfficeNotice::class);
    }

    public function test_reports_dashboard_and_menu(): void
    {
        $e = $this->started();
        $this->query($e);
        $this->finding($e);

        foreach (['coverage', 'queries', 'findings', 'vouchers'] as $report) {
            $this->actingAs($this->auditor)->get(route('internal-audit.reports', ['report' => $report]))->assertOk();
        }
        $this->get(route('internal-audit.reports', ['report' => 'findings', 'export' => 'csv']))->assertOk();
        $this->actingAs($this->dirA)->get(route('internal-audit.reports', ['report' => 'findings']))->assertOk()->assertSee('Advances retired late');
        $this->get(route('internal-audit.reports', ['report' => 'coverage']))->assertForbidden();
        $this->actingAs($this->staffB)->get(route('internal-audit.reports'))->assertForbidden();

        $this->actingAs($this->head)->get(route('dashboard'))->assertOk()->assertSee('Internal audit')->assertSee('Audit programme');
        $this->actingAs($this->dirA)->get(route('dashboard'))->assertOk()->assertSee('Audit queries waiting for a reply');
        $this->actingAs($this->staffB)->get(route('dashboard'))->assertOk()->assertDontSee('Audit findings');
        foreach (['engagements.index', 'queries.index', 'findings.index', 'programmes.index', 'vouchers.index'] as $page) {
            $this->actingAs($this->auditor)->get(route('internal-audit.'.$page))->assertOk();
        }
        $this->actingAs($this->dirA)->get(route('internal-audit.findings.index'))->assertOk()->assertSee('Advances retired late');
        $this->actingAs($this->auditor)->get(route('internal-audit.queries.create', ['engagement' => $e->id]))->assertOk();
        $this->get(route('internal-audit.findings.create', ['engagement' => $e->id]))->assertOk();
        $this->actingAs($this->head)->get(route('internal-audit.engagements.edit', $this->engagement(['title' => 'Another'])))->assertOk();
    }
}
