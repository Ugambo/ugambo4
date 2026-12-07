<?php

namespace Tests\Feature\TaxAudit;

use App\Enums\AuditOutcome;
use App\Enums\AuditPlanStatus;
use App\Enums\AuditStatus;
use App\Enums\EnforcementStatus;
use App\Enums\Rank;
use App\Models\AuditCase;
use App\Models\AuditPlan;
use App\Models\EmployerReturn;
use App\Models\EnforcementCase;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\TaxAudit\AuditService;
use App\Services\TaxAudit\EnforcementService;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Directorate A stands in for Tax Audit & Compliance (its Director is the manager) and
 * Directorate B for Legal Services. Staff A is a tax auditor; Staff A2 has no tax audit role.
 */
class TaxAuditTest extends DocumentTestCase
{
    private User $auditor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-06 09:00');
        config(['eoffice.tax_audit_department' => 'DIRA', 'eoffice.legal_department' => 'DIRB']);
        $this->auditor = $this->staffA->assignRole(Roles::TAX_AUDITOR);
    }

    private function audits(): AuditService
    {
        return app(AuditService::class);
    }

    private function casePayload(array $overrides = []): array
    {
        return array_merge([
            'taxpayer_name' => 'Sample Bottling Ltd', 'tin' => '1000-0001', 'taxpayer_type' => 'employer', 'address' => 'Industrial Layout',
            'selection_reason' => 'PAYE fell while the payroll grew.', 'audit_type' => 'field', 'period_from' => '2023-01-01', 'period_to' => '2025-12-31',
        ], $overrides);
    }

    /** An approved plan with one case led by the auditor, notice issued and audit started. */
    private function caseInProgress(): AuditCase
    {
        $plan = $this->audits()->createPlan(['year' => 2026, 'title' => '2026 plan'], $this->auditor);
        $case = $this->audits()->openCase($this->casePayload(), $this->auditor, $plan);
        $this->audits()->submitPlan($plan, $this->auditor);
        $this->audits()->decidePlan($plan->fresh(), $this->dirA, true, null);
        $this->audits()->assignTeam($case, $this->auditor->id, [], $this->dirA);
        $this->audits()->issueNotice($case->fresh(), now()->subDays(20)->toImmutable(), [['description' => 'Payroll', 'due_on' => '2026-11-30']], null, $this->auditor);
        $this->audits()->startAudit($case->fresh(), now()->subDays(10)->toImmutable(), null, $this->auditor);

        return $case->fresh();
    }

    private function withFinding(AuditCase $case, float $due = 1_000_000, float $paid = 600_000, float $penalty = 40_000, float $interest = 10_000): AuditCase
    {
        $this->audits()->saveFinding($case, ['description' => '2024: allowances not taxed', 'tax_due' => $due, 'tax_paid' => $paid, 'penalty' => $penalty, 'interest' => $interest], $this->auditor);

        return $case->fresh();
    }

    public function test_plan_is_prepared_submitted_and_approved_before_any_notice_goes_out(): void
    {
        Notification::fake();
        $this->actingAs($this->auditor)->post(route('tax-audit.plans.store'), ['year' => 2026, 'title' => '2026 plan'])->assertRedirect();
        $plan = AuditPlan::firstOrFail();
        $this->post(route('tax-audit.plans.submit', $plan))->assertSessionHasErrors('plan');

        $this->post(route('tax-audit.cases.store'), $this->casePayload(['audit_plan_id' => $plan->id, 'lead_id' => $this->auditor->id]))->assertRedirect(route('tax-audit.plans.show', $plan));
        $case = AuditCase::firstOrFail();
        $this->assertNull($case->lead_id, 'An auditor does not choose the lead');
        $this->assertMatchesRegularExpression('#^KTIRS/DIRA/AUD/2026/\d{4}$#', $case->number);

        // A manager assigns the team; the notice still waits for the approved plan
        $this->actingAs($this->dirA)->post(route('tax-audit.cases.team', $case), ['lead_id' => $this->auditor->id])->assertSessionHasNoErrors();
        $this->actingAs($this->auditor)->post(route('tax-audit.cases.notice', $case), ['issued_on' => '2026-12-01'])->assertSessionHasErrors('issued_on');

        $this->post(route('tax-audit.plans.submit', $plan))->assertSessionHasNoErrors();
        $this->assertSame(AuditPlanStatus::Submitted, $plan->fresh()->status);
        Notification::assertSentTo($this->dirA, OfficeNotice::class);
        $this->post(route('tax-audit.cases.store'), $this->casePayload(['audit_plan_id' => $plan->id]))->assertForbidden();
        $this->post(route('tax-audit.plans.decide', $plan), ['decision' => 'approve'])->assertForbidden();

        $this->actingAs($this->dirA)->post(route('tax-audit.plans.decide', $plan), ['decision' => 'return'])->assertSessionHasErrors('note');
        $this->post(route('tax-audit.plans.decide', $plan), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(AuditPlanStatus::Approved, $plan->fresh()->status);

        $this->actingAs($this->auditor)->post(route('tax-audit.cases.notice', $case), ['issued_on' => '2026-12-01', 'documents' => [['description' => 'Payroll', 'due_on' => '2026-12-15'], ['description' => '']]])
            ->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(AuditStatus::Notified, $case->status);
        $this->assertSame(1, $case->documentsRequested()->count());
        $this->get(route('tax-audit.cases.letter', [$case, 'notice']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('tax-audit.cases.letter', [$case, 'findings']))->assertNotFound();
    }

    public function test_an_audit_runs_from_findings_to_payment_and_settlement(): void
    {
        Notification::fake();
        $case = $this->caseInProgress();
        $this->actingAs($this->auditor)->post(route('tax-audit.cases.issue-findings', $case), ['issued_on' => '2026-12-01'])->assertSessionHasErrors('issued_on');

        $this->post(route('tax-audit.cases.findings.store', $case), ['description' => 'PAYE on allowances', 'tax_due' => 1_000_000, 'tax_paid' => 600_000, 'penalty' => 40_000, 'interest' => 10_000])
            ->assertSessionHasNoErrors();
        $this->post(route('tax-audit.cases.findings.store', $case), ['description' => 'Overpaid WHT', 'tax_due' => 100_000, 'tax_paid' => 150_000])->assertSessionHasNoErrors();
        $this->assertSame(450_000.0, $case->fresh()->assessed(), 'An overpayment does not reduce what else is due');

        $this->post(route('tax-audit.cases.issue-findings', $case), ['issued_on' => '2026-12-01'])->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(AuditStatus::FindingsIssued, $case->status);
        $this->assertSame('2026-12-22', $case->response_due_on->toDateString());
        $this->get(route('tax-audit.cases.letter', [$case, 'findings']))->assertOk();
        $this->post(route('tax-audit.cases.findings.store', $case), ['description' => 'Late item', 'tax_due' => 10])->assertSessionHasErrors('action');

        $this->post(route('tax-audit.cases.response', $case), ['response' => 'accepted', 'responded_on' => '2026-12-03'])->assertSessionHasNoErrors();
        $this->post(route('tax-audit.cases.collections', $case), ['received_on' => '2026-12-04', 'amount' => 500_000, 'reference' => 'RRR-1'])->assertSessionHasErrors('amount');
        $this->post(route('tax-audit.cases.collections', $case), ['received_on' => '2026-12-04', 'amount' => 200_000, 'reference' => 'RRR-1'])->assertSessionHasNoErrors();

        $this->actingAs($this->dirA)->post(route('tax-audit.cases.close', $case), ['outcome' => 'settled'])->assertSessionHasErrors('outcome');
        $this->actingAs($this->auditor)->post(route('tax-audit.cases.collections', $case), ['received_on' => '2026-12-05', 'amount' => 250_000, 'reference' => 'RRR-2'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'paid in full'));
        $this->post(route('tax-audit.cases.close', $case), ['outcome' => 'settled'])->assertForbidden();

        $this->actingAs($this->dirA)->post(route('tax-audit.cases.close', $case), ['outcome' => 'settled'])->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(AuditStatus::Closed, $case->status);
        $this->assertSame(AuditOutcome::Settled, $case->outcome);
        $this->assertSame(450_000.0, $case->collected());
        $this->actingAs($this->auditor)->post(route('tax-audit.cases.events', $case), ['kind' => 'note', 'happened_on' => '2026-12-06', 'note' => 'Late note'])->assertForbidden();

        $this->get(route('tax-audit.cases.show', $case))->assertOk()->assertSee('Additional tax settled')->assertSee('₦450,000.00');
    }

    public function test_objection_leads_to_revised_findings_and_closing_rules_hold(): void
    {
        Notification::fake();
        $case = $this->withFinding($this->caseInProgress());
        $this->audits()->issueFindings($case, now()->subDays(5)->toImmutable(), null, $this->auditor);

        $this->actingAs($this->auditor)->post(route('tax-audit.cases.response', $case), ['response' => 'objected', 'responded_on' => '2026-12-05'])->assertSessionHasErrors('grounds');
        $this->post(route('tax-audit.cases.response', $case), ['response' => 'objected', 'responded_on' => '2026-12-05', 'grounds' => 'Casual workers are not employees.'])->assertSessionHasNoErrors();
        $this->assertSame(AuditStatus::Objected, $case->fresh()->status);
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Objection'));

        $finding = $case->findings()->first();
        $this->put(route('tax-audit.cases.findings.update', [$case, $finding]), ['description' => 'Revised', 'tax_due' => 800_000, 'tax_paid' => 600_000])->assertSessionHasNoErrors();
        $this->post(route('tax-audit.cases.issue-findings', $case), ['issued_on' => '2026-12-06'])->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(200_000.0, $case->assessed());
        $this->assertTrue($case->events()->where('kind', 'revised')->exists());

        $this->actingAs($this->dirA)->post(route('tax-audit.cases.close', $case), ['outcome' => 'nil', 'note' => 'x'])->assertSessionHasErrors('outcome');
        $this->post(route('tax-audit.cases.close', $case), ['outcome' => 'withdrawn'])->assertSessionHasErrors('note');
        $this->post(route('tax-audit.cases.close', $case), ['outcome' => 'withdrawn', 'note' => 'Taxpayer wound up.'])->assertSessionHasNoErrors();
        $this->post(route('tax-audit.cases.reopen', $case), ['note' => 'Liquidator found assets.'])->assertSessionHasNoErrors();
        $this->assertSame(AuditStatus::Agreed, $case->fresh()->status);
    }

    public function test_instalments_and_legal_referral_are_for_managers_and_legal_sees_only_its_cases(): void
    {
        Notification::fake();
        $case = $this->withFinding($this->caseInProgress());
        $this->audits()->issueFindings($case, now()->subDays(5)->toImmutable(), null, $this->auditor);
        $other = $this->audits()->openCase($this->casePayload(['taxpayer_name' => 'Other Ltd']), $this->dirA);

        $this->actingAs($this->auditor)->post(route('tax-audit.cases.instalments', $case), ['instalments' => 4, 'first_on' => '2027-01-10'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('tax-audit.cases.instalments', $case), ['instalments' => 4, 'first_on' => '2027-01-10'])->assertSessionHasNoErrors();
        $this->assertSame(AuditStatus::Instalments, $case->fresh()->status);

        $this->actingAs($this->dirB)->get(route('tax-audit.cases.show', $case))->assertForbidden();
        $this->actingAs($this->auditor)->post(route('tax-audit.cases.legal', $case), ['note' => 'Recover it'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('tax-audit.cases.legal', $case), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('tax-audit.cases.legal', $case), ['note' => 'Payments stopped. Recover the balance.'])->assertSessionHasNoErrors();
        $this->assertSame(AuditStatus::Legal, $case->fresh()->status);
        Notification::assertSentTo($this->dirB, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Legal'));

        $this->actingAs($this->dirB)->get(route('tax-audit.cases.show', $case))->assertOk()->assertDontSee('Assign the team');
        $this->get(route('tax-audit.cases.show', $other))->assertForbidden();
        $this->get(route('tax-audit.cases.index'))->assertOk()->assertSee('Sample Bottling Ltd')->assertDontSee('Other Ltd');
        $this->get(route('tax-audit.plans.index'))->assertForbidden();
        $this->post(route('tax-audit.cases.collections', $case), ['received_on' => '2026-12-06', 'amount' => 10, 'reference' => 'X'])->assertForbidden();
    }

    public function test_access_is_limited_to_tax_audit_and_team_members(): void
    {
        $case = $this->caseInProgress();
        $other = $this->audits()->openCase($this->casePayload(['taxpayer_name' => 'Other Ltd']), $this->dirA);
        $internalAuditor = $this->userOfRank(Rank::Staff, ['name' => 'Internal Auditor', 'directorate_id' => $this->b->id])->assignRole(Roles::AUDITOR);

        foreach ([$this->staffB, $internalAuditor, $this->hr] as $outsider) {
            $this->actingAs($outsider)->get(route('tax-audit.cases.index'))->assertForbidden();
            $this->get(route('tax-audit.cases.show', $case))->assertForbidden();
            $this->get(route('tax-audit.enforcement.index'))->assertForbidden();
            $this->get(route('tax-audit.reports'))->assertForbidden();
            $this->get(route('dashboard'))->assertOk()->assertDontSee('Audit cases');
        }

        // A member of one team sees that case only, and cannot reach plans or reports
        $this->audits()->assignTeam($case, $this->auditor->id, [$this->staffA2->id], $this->dirA);
        $this->actingAs($this->staffA2)->get(route('tax-audit.cases.index'))->assertOk()->assertSee('Sample Bottling Ltd')->assertDontSee('Other Ltd');
        $this->get(route('tax-audit.cases.show', $other))->assertForbidden();
        $this->get(route('tax-audit.plans.index'))->assertForbidden();
        $this->get(route('tax-audit.reports'))->assertForbidden();
        $this->post(route('tax-audit.cases.events', $case), ['kind' => 'visit', 'happened_on' => '2026-12-05', 'note' => 'Visited the plant.', 'attachments' => [UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf')]])
            ->assertSessionHasNoErrors();
        $attachment = $case->attachments()->firstOrFail();
        $this->get(route('tax-audit.cases.attachment', [$case, $attachment]))->assertOk();
        $this->get(route('tax-audit.cases.attachment', [$other, $attachment]))->assertForbidden();

        // An auditor who is not on the team can read the case but not work on it
        $otherAuditor = $this->userOfRank(Rank::Staff, ['name' => 'Second Auditor', 'directorate_id' => $this->a->id])->assignRole(Roles::TAX_AUDITOR);
        $this->actingAs($otherAuditor)->get(route('tax-audit.cases.show', $case))->assertOk();
        $this->post(route('tax-audit.cases.events', $case), ['kind' => 'note', 'happened_on' => '2026-12-05', 'note' => 'x'])->assertForbidden();
        $this->post(route('tax-audit.cases.store'), $this->casePayload())->assertForbidden();

        // The EC and the supervising ED see everything; the dashboard shows the panel
        $this->actingAs($this->ec)->get(route('tax-audit.cases.index'))->assertOk()->assertSee('Other Ltd');
        $this->actingAs($this->ed)->get(route('tax-audit.reports'))->assertOk();
        $this->actingAs($this->auditor)->get(route('dashboard'))->assertOk()->assertSee('Tax audit')->assertSee('Open audits');
        $this->get(route('tax-audit.cases.show', $case))->assertOk()->assertSee('Issue the findings');
    }

    public function test_dates_cannot_be_in_the_future_or_out_of_order(): void
    {
        $plan = $this->audits()->createPlan(['year' => 2026, 'title' => 'P'], $this->auditor);
        $this->actingAs($this->auditor)->post(route('tax-audit.cases.store'), $this->casePayload(['audit_plan_id' => $plan->id, 'period_from' => '2025-01-01', 'period_to' => '2024-01-01']))
            ->assertSessionHasErrors('period_to');
        $case = $this->audits()->openCase($this->casePayload(), $this->dirA);
        $this->audits()->assignTeam($case, $this->auditor->id, [], $this->dirA);
        $this->post(route('tax-audit.cases.notice', $case), ['issued_on' => '2026-12-10'])->assertSessionHasErrors('issued_on');
        $this->post(route('tax-audit.cases.notice', $case), ['issued_on' => '2026-12-04'])->assertSessionHasNoErrors();
        $this->post(route('tax-audit.cases.start', $case), ['started_on' => '2026-12-01'])->assertSessionHasErrors('started_on');
        $this->post(route('tax-audit.cases.start', $case), ['started_on' => '2026-12-05'])->assertSessionHasNoErrors();
        $this->assertSame(AuditStatus::InProgress, $case->fresh()->status);
    }

    public function test_enforcement_runs_from_visit_to_demand_payment_and_legal(): void
    {
        Notification::fake();
        $this->actingAs($this->staffA2)->get(route('tax-audit.enforcement.create'))->assertForbidden();
        $this->actingAs($this->auditor)->post(route('tax-audit.enforcement.store'), [
            'business_name' => 'Corner Filling Station', 'address' => 'Kofar Kaura', 'finding' => 'not_remitting', 'visited_on' => '2026-12-01', 'follow_up_on' => '2026-12-05',
            'visit_note' => 'PAYE deducted, not remitted.',
        ])->assertRedirect();
        $case = EnforcementCase::firstOrFail();
        $this->assertMatchesRegularExpression('#^KTIRS/DIRA/ENF/2026/\d{4}$#', $case->number);
        $this->assertSame($this->auditor->id, $case->officer_id);
        $this->assertSame(1, $case->steps()->count());

        $this->get(route('tax-audit.enforcement.index', ['due' => 1]))->assertOk()->assertSee('Corner Filling Station');
        $this->post(route('tax-audit.enforcement.steps', $case), ['action' => 'demand_notice', 'done_on' => '2026-12-02'])->assertSessionHasErrors('amount');
        $this->post(route('tax-audit.enforcement.steps', $case), ['action' => 'demand_notice', 'done_on' => '2026-12-02', 'amount' => 300_000, 'follow_up_on' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->post(route('tax-audit.enforcement.steps', $case), ['action' => 'payment', 'done_on' => '2026-12-03', 'amount' => 400_000])->assertSessionHasErrors('amount');
        $this->post(route('tax-audit.enforcement.steps', $case), ['action' => 'payment', 'done_on' => '2026-12-03', 'amount' => 100_000, 'follow_up_on' => '2026-12-20'])->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(200_000.0, $case->outstanding());
        $this->get(route('tax-audit.enforcement.index', ['due' => 1]))->assertDontSee('Corner Filling Station');
        $this->get(route('tax-audit.enforcement.demand', $case))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->dirB)->get(route('tax-audit.enforcement.show', $case))->assertForbidden();
        $this->actingAs($this->auditor)->post(route('tax-audit.enforcement.resolve', $case), ['status' => 'legal', 'note' => 'Refused to pay the balance.'])->assertSessionHasNoErrors();
        $this->assertSame(EnforcementStatus::Legal, $case->fresh()->status);
        Notification::assertSentTo($this->dirB, OfficeNotice::class);
        $this->actingAs($this->dirB)->get(route('tax-audit.enforcement.show', $case))->assertOk()->assertSee('Corner Filling Station');
        $this->get(route('tax-audit.enforcement.index', ['status' => 'all']))->assertOk()->assertSee('Corner Filling Station');

        $this->actingAs($this->auditor)->post(route('tax-audit.enforcement.resolve', $case), ['status' => 'complied', 'note' => 'Paid after the suit.'])->assertSessionHasNoErrors();
        $this->get(route('tax-audit.enforcement.index'))->assertDontSee('Corner Filling Station');
        $this->get(route('tax-audit.enforcement.index', ['status' => 'all']))->assertSee('Corner Filling Station');
        $this->post(route('tax-audit.enforcement.steps', $case), ['action' => 'reminder', 'done_on' => '2026-12-06'])->assertForbidden();
    }

    public function test_employer_returns_are_tracked_imported_and_reminded(): void
    {
        $this->actingAs($this->auditor)->post(route('tax-audit.employers.store'), ['year' => 2025, 'employer_name' => 'Sample Hospital'])->assertSessionHasNoErrors();
        $this->post(route('tax-audit.employers.store'), ['year' => 2025, 'employer_name' => 'Sample Hospital'])->assertSessionHasErrors('employer_name');

        $csv = "employer_name,tin,address,office_code,received_on,staff_count,total_emoluments,paye_deducted\n"
            ."Sample Hospital,3000-1,,,15/01/2026,120,\"240,000,000\",19800000\n"
            ."Late Motors,3000-2,,,2026-02-20,40,52000000,2100000\n"
            ."Silent Quarry,3000-3,,,,,,\n";
        $bad = "employer_name,received_on,staff_count\nGood Ltd,2026-01-10,5\n,2026-01-10,5\nBad Date Ltd,32/13/2026,x\n";
        $this->post(route('tax-audit.employers.import.store'), ['year' => 2025, 'file' => UploadedFile::fake()->createWithContent('bad.csv', $bad)])
            ->assertOk()->assertSee('employer_name is required')->assertSee('received_on must be a date')->assertSee('staff_count must be a number');
        $this->assertSame(1, EmployerReturn::count());
        $this->post(route('tax-audit.employers.import.store'), ['year' => 2025, 'file' => UploadedFile::fake()->createWithContent('r.csv', $csv)])->assertRedirect(route('tax-audit.employers.index', ['year' => 2025]));

        $returns = EmployerReturn::where('year', 2025)->get()->keyBy('employer_name');
        $this->assertCount(3, $returns);
        $this->assertSame('received', $returns['Sample Hospital']->state());
        $this->assertSame(240_000_000.0, (float) $returns['Sample Hospital']->total_emoluments);
        $this->assertSame('late', $returns['Late Motors']->state());
        $this->assertSame('outstanding', $returns['Silent Quarry']->state());

        $this->get(route('tax-audit.employers.index', ['year' => 2025]))->assertOk()->assertSee('Received late')->assertSee('Outstanding');
        $this->get(route('tax-audit.employers.index', ['year' => 2025, 'state' => 'pending']))->assertSee('Silent Quarry')->assertDontSee('Late Motors');
        $this->get(route('tax-audit.employers.template', ['year' => 2025]))->assertOk();

        $this->post(route('tax-audit.employers.remind'), ['year' => 2025])->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(1, $returns['Silent Quarry']->fresh()->reminders);
        $this->assertSame(0, (int) $returns['Late Motors']->fresh()->reminders);

        // This year's returns are not due yet; the list can start from last year's
        $this->post(route('tax-audit.employers.copy'), ['year' => 2026])->assertSessionHasNoErrors();
        $this->assertSame(3, EmployerReturn::where('year', 2026)->count());
        $this->post(route('tax-audit.employers.remind'), ['year' => 2026])->assertSessionHasErrors('ids');
        $this->put(route('tax-audit.employers.update', EmployerReturn::where('year', 2026)->first()), ['received_on' => '2026-12-01', 'staff_count' => 10])->assertSessionHasNoErrors();
        $this->put(route('tax-audit.employers.update', EmployerReturn::where('year', 2026)->first()), ['received_on' => '2026-12-09'])->assertSessionHasErrors('received_on');

        $this->actingAs($this->staffA2)->get(route('tax-audit.employers.index'))->assertForbidden();
        $this->actingAs($this->ec)->post(route('tax-audit.employers.store'), ['year' => 2025, 'employer_name' => 'EC Ltd'])->assertSessionHasNoErrors();
    }

    public function test_reports_render_and_export(): void
    {
        $case = $this->withFinding($this->caseInProgress());
        $this->audits()->issueFindings($case, now()->subDays(30)->toImmutable(), null, $this->auditor);
        $this->audits()->recordCollection($case->fresh(), ['received_on' => '2026-12-01', 'amount' => 100_000, 'reference' => 'RRR-9'], $this->auditor);
        EmployerReturn::create(['year' => 2025, 'employer_name' => 'Silent Quarry', 'recorded_by' => $this->auditor->id]);
        app(EnforcementService::class)->open(['business_name' => 'Corner Shop', 'address' => 'Market', 'finding' => 'unregistered', 'visited_on' => '2026-12-01'], $this->auditor);

        $this->actingAs($this->dirA);
        foreach (['cases', 'assessed', 'ageing', 'defaulters', 'enforcement', 'workload'] as $report) {
            $this->get(route('tax-audit.reports', $report))->assertOk();
        }
        $this->get(route('tax-audit.reports', 'assessed'))->assertSee('Sample Bottling Ltd')->assertSee('450,000');
        $this->get(route('tax-audit.reports', 'defaulters'))->assertSee('Silent Quarry')->assertSee('350,000');
        $this->get(route('tax-audit.reports', 'enforcement'))->assertSee('Not registered for tax');
        $this->get(route('tax-audit.reports', ['report' => 'workload']))->assertSee('Staff A');
        $csv = $this->get(route('tax-audit.reports', ['report' => 'cases', 'export' => 'csv']))->assertOk();
        $this->assertStringContainsString('Sample Bottling Ltd', $csv->streamedContent());
        $this->get(route('tax-audit.reports', ['report' => 'ageing', 'export' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('tax-audit.reports', 'nope'))->assertNotFound();
    }

    public function test_reminders_tell_each_person_once_what_is_overdue(): void
    {
        Notification::fake();
        $case = $this->withFinding($this->caseInProgress());
        $this->audits()->issueFindings($case, now()->subDays(30)->toImmutable(), null, $this->auditor);
        $enforcement = app(EnforcementService::class);
        $enforcement->open(['business_name' => 'Due Shop', 'address' => 'Market', 'finding' => 'unregistered', 'visited_on' => '2026-11-20', 'follow_up_on' => '2026-12-01'], $this->auditor);
        $legal = $enforcement->open(['business_name' => 'Legal Shop', 'address' => 'Market', 'finding' => 'unregistered', 'visited_on' => '2026-11-20', 'follow_up_on' => '2026-12-01', 'officer_id' => $this->staffA2->id], $this->auditor);
        $enforcement->resolve($legal, EnforcementStatus::Legal, 'Sue.', $this->auditor);
        Notification::fake();

        $this->artisan('taxaudit:reminders')->assertSuccessful();
        Notification::assertSentToTimes($this->auditor, OfficeNotice::class, 1);
        Notification::assertSentTo($this->auditor, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'response is overdue') && str_contains($n->detail, '1 enforcement follow-up'));
        Notification::assertNotSentTo($this->staffA2, OfficeNotice::class);
        $this->actingAs($this->auditor)->get(route('dashboard'))->assertSee('with the taxpayer\'s response overdue', false);
    }
}
