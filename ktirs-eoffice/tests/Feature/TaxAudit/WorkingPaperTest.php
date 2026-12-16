<?php

namespace Tests\Feature\TaxAudit;

use App\Enums\AuditStatus;
use App\Models\AuditCase;
use App\Models\WorkingPaper;
use App\Notifications\OfficeNotice;
use App\Services\TaxAudit\AuditService;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/** Working papers on a tax audit case: Directorate A stands in for Tax Audit (Director A manages), Staff A leads the case. */
class WorkingPaperTest extends DocumentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00');
        config(['eoffice.tax_audit_department' => 'DIRA', 'eoffice.legal_department' => 'DIRB']);
        $this->staffA->assignRole(Roles::TAX_AUDITOR);
        $this->staffA2->assignRole(Roles::TAX_AUDITOR);
    }

    private function caseInProgress(): AuditCase
    {
        $audits = app(AuditService::class);
        $plan = $audits->createPlan(['year' => 2026, 'title' => '2026 plan'], $this->staffA);
        $case = $audits->openCase([
            'taxpayer_name' => 'Sample Bottling Ltd', 'tin' => '1000-0001', 'taxpayer_type' => 'employer', 'address' => 'Industrial Layout',
            'selection_reason' => 'PAYE fell.', 'audit_type' => 'field', 'period_from' => '2023-01-01', 'period_to' => '2025-12-31',
        ], $this->staffA, $plan);
        $audits->submitPlan($plan, $this->staffA);
        $audits->decidePlan($plan->fresh(), $this->dirA, true, null);
        $audits->assignTeam($case, $this->staffA->id, [], $this->dirA);
        $audits->issueNotice($case->fresh(), now()->subDays(20)->toImmutable(), [['description' => 'Payroll', 'due_on' => '2026-11-30']], null, $this->staffA);
        $audits->startAudit($case->fresh(), now()->subDays(10)->toImmutable(), null, $this->staffA);
        $audits->saveFinding($case->fresh(), ['description' => '2024: allowances not taxed', 'tax_due' => 1_000_000, 'tax_paid' => 600_000, 'penalty' => 0, 'interest' => 0], $this->staffA);

        return $case->fresh();
    }

    public function test_findings_wait_for_the_papers_to_be_reviewed_by_the_lead_or_a_manager(): void
    {
        Notification::fake();
        $case = $this->caseInProgress();

        $this->actingAs($this->staffA2)->post(route('tax-audit.cases.papers.store', $case), ['title' => 'x', 'work_done' => 'y'])->assertForbidden();
        $this->actingAs($this->staffA)->post(route('tax-audit.cases.papers.store', $case), [
            'title' => 'PAYE reconciliation 2024', 'work_done' => 'Payroll against PAYE returns.', 'conclusion' => 'Allowances left out of the taxable pay.',
        ])->assertSessionHasNoErrors();
        $paper = WorkingPaper::latest('id')->first();
        $this->assertSame('WP-01', $paper->reference);
        $this->actingAs($this->staffA)->get(route('tax-audit.cases.show', $case))->assertOk()->assertSee('PAYE reconciliation 2024');
        $this->actingAs($this->staffB)->get(route('working-papers.show', $paper))->assertForbidden();

        $this->actingAs($this->staffA)->post(route('tax-audit.cases.issue-findings', $case), ['issued_on' => '2026-12-07'])->assertSessionHasErrors('issued_on');

        $this->actingAs($this->staffA)->post(route('working-papers.submit', $paper))->assertSessionHasNoErrors();
        Notification::assertSentTo($this->dirA, OfficeNotice::class);
        $this->actingAs($this->staffA)->post(route('working-papers.review', $paper), ['decision' => 'reviewed'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('working-papers.review', $paper), ['decision' => 'reviewed', 'review_note' => 'Agreed.'])->assertSessionHasNoErrors();

        $this->actingAs($this->staffA)->post(route('tax-audit.cases.issue-findings', $case), ['issued_on' => '2026-12-07'])->assertSessionHasNoErrors();
        $this->assertSame(AuditStatus::FindingsIssued, $case->fresh()->status);
        $this->assertTrue($case->events()->where('kind', 'papers')->exists());
    }
}
