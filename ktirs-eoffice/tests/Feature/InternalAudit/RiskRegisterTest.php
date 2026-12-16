<?php

namespace Tests\Feature\InternalAudit;

use App\Enums\EngagementStatus;
use App\Enums\PaperStatus;
use App\Enums\Rank;
use App\Enums\RiskLevel;
use App\Enums\RiskStatus;
use App\Models\AuditEngagement;
use App\Models\AuditRisk;
use App\Models\Directorate;
use App\Models\InternalAuditFinding;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use App\Support\WorkingPaperAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Phase 27 in Internal Audit: the risk register and working papers. IAU stands in for Internal Audit
 * (its head manages, two internal auditors); Directorate A is audited (Director A heads it).
 */
class RiskRegisterTest extends DocumentTestCase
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

    private function risk(array $overrides = []): AuditRisk
    {
        $this->actingAs($this->auditor)->post(route('internal-audit.risks.store'), array_merge([
            'title' => 'Cash collected at the counter not banked the same day', 'description' => 'Cash kept overnight could be lost or misused.',
            'category' => 'financial', 'directorate_id' => $this->a->id, 'likelihood' => 4, 'impact' => 4, 'controls' => 'Daily cash book.',
            'control_rating' => 'partial', 'mitigation' => 'Bank before 3 pm daily.', 'target_on' => '2027-01-31',
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return AuditRisk::latest('id')->first();
    }

    private function fieldwork(): AuditEngagement
    {
        $this->actingAs($this->head)->post(route('internal-audit.engagements.store'), [
            'kind' => 'regular', 'title' => 'Audit of cash handling', 'directorate_id' => $this->a->id, 'quarter' => 4,
            'starts_on' => '2026-12-07', 'ends_on' => '2026-12-18', 'objectives' => 'Check cash handling.', 'lead_id' => $this->auditor->id, 'team_ids' => [$this->auditor2->id],
        ])->assertSessionHasNoErrors();
        $e = AuditEngagement::latest('id')->first();
        $this->actingAs($this->auditor)->post(route('internal-audit.engagements.start', $e))->assertSessionHasNoErrors();

        return $e->fresh();
    }

    public function test_auditors_record_and_rate_risks_and_the_department_head_is_told(): void
    {
        Notification::fake();
        $risk = $this->risk();

        $this->assertMatchesRegularExpression('#^KTIRS/IAU/RSK/2026/\d{4}$#', $risk->number);
        $this->assertSame(16, $risk->score);
        $this->assertSame(RiskLevel::Critical, $risk->level());
        $this->assertSame($this->dirA->id, $risk->owner_id, 'the head of the department owns it when nobody else is named');
        $this->assertSame('2027-03-07', $risk->review_on->toDateString(), 'high and critical risks are reviewed every 3 months');
        Notification::assertSentTo($this->dirA, OfficeNotice::class);

        $low = $this->risk(['title' => 'Stationery runs out', 'likelihood' => 2, 'impact' => 2]);
        $this->assertSame(RiskLevel::Low, $low->level());
        $this->assertSame('2027-06-07', $low->review_on->toDateString());

        // Only Internal Audit keeps the register
        $this->actingAs($this->staffA)->get(route('internal-audit.risks.create'))->assertForbidden();
        $this->actingAs($this->dirA)->post(route('internal-audit.risks.store'), ['title' => 'x', 'description' => 'y', 'category' => 'fraud', 'directorate_id' => $this->a->id, 'likelihood' => 1, 'impact' => 1])
            ->assertForbidden();
    }

    public function test_the_heat_map_and_register_show_each_reader_what_they_may_see(): void
    {
        $risk = $this->risk();
        $this->risk(['title' => 'Directorate B risk', 'directorate_id' => $this->b->id, 'likelihood' => 2, 'impact' => 3]);

        $this->actingAs($this->auditor)->get(route('internal-audit.risks.index'))->assertOk()
            ->assertSee('Heat map')->assertSee($risk->title)->assertSee('Directorate B risk');
        $this->actingAs($this->dirA)->get(route('internal-audit.risks.index'))->assertOk()
            ->assertSee($risk->title)->assertDontSee('Directorate B risk');
        $this->actingAs($this->dirA)->get(route('internal-audit.risks.show', $risk))->assertOk();
        $this->actingAs($this->staffB)->get(route('internal-audit.risks.show', $risk))->assertForbidden();
        $this->actingAs($this->ec)->get(route('internal-audit.risks.index', ['cell' => '4-4']))->assertOk()->assertSee($risk->title)->assertDontSee('Directorate B risk');

        $this->actingAs($this->auditor)->get(route('internal-audit.reports', 'risks'))->assertOk()->assertSee('Open risks by department');
        $this->actingAs($this->dirA)->get(route('internal-audit.reports', ['report' => 'risks', 'export' => 'csv']))->assertOk();
    }

    public function test_reviews_reset_the_cycle_the_owner_reports_progress_and_a_manager_closes(): void
    {
        $risk = $this->risk();
        Notification::fake();

        $this->travelTo('2027-03-08 10:00');
        $this->assertTrue($risk->fresh()->isReviewDue());
        $this->actingAs($this->auditor)->post(route('internal-audit.risks.review', $risk), [
            'likelihood' => 2, 'impact' => 4, 'residual_likelihood' => 1, 'residual_impact' => 3, 'control_rating' => 'effective', 'note' => 'Cash now banked daily.',
        ])->assertSessionHasNoErrors();
        $risk->refresh();
        $this->assertSame(8, $risk->score);
        $this->assertSame(RiskLevel::Medium, $risk->level());
        $this->assertSame(3, $risk->residualScore());
        $this->assertSame('2027-09-08', $risk->review_on->toDateString());
        $this->assertStringContainsString('down from 16', $risk->events()->where('kind', 'review')->first()->body);

        $this->actingAs($this->staffA)->post(route('internal-audit.risks.progress', $risk), ['body' => 'Done'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('internal-audit.risks.progress', $risk), ['body' => 'Night safe installed.'])->assertSessionHasNoErrors();
        $this->assertSame(RiskStatus::Treating, $risk->fresh()->status);
        Notification::assertSentTo($this->head, OfficeNotice::class);

        $this->actingAs($this->auditor)->post(route('internal-audit.risks.close', $risk), ['closing_note' => 'x'])->assertForbidden();
        $this->actingAs($this->head)->post(route('internal-audit.risks.close', $risk), ['closing_note' => 'Counter collection stopped.'])->assertSessionHasNoErrors();
        $this->assertSame(RiskStatus::Closed, $risk->fresh()->status);
        $this->actingAs($this->auditor)->post(route('internal-audit.risks.review', $risk), ['likelihood' => 1, 'impact' => 1, 'note' => 'x'])->assertSessionHasErrors('note');
    }

    public function test_audits_and_findings_link_to_the_register(): void
    {
        Notification::fake();
        $risk = $this->risk();
        $e = $this->fieldwork();

        $this->actingAs($this->auditor2)->post(route('internal-audit.engagements.risks', $e), ['risk_ids' => [$risk->id]])->assertForbidden();
        $this->actingAs($this->auditor)->post(route('internal-audit.engagements.risks', $e), ['risk_ids' => [$risk->id]])->assertSessionHasNoErrors();
        $this->assertSame([$risk->id], $e->risks()->pluck('audit_risks.id')->all());

        $this->actingAs($this->auditor)->post(route('internal-audit.findings.store'), [
            'audit_engagement_id' => $e->id, 'directorate_id' => $this->a->id, 'audit_risk_id' => $risk->id, 'title' => 'Cash kept overnight',
            'observation' => 'Three nights in November.', 'risk' => 'high', 'recommendation' => 'Bank daily.',
        ])->assertSessionHasNoErrors();
        $finding = InternalAuditFinding::latest('id')->first();
        $this->assertSame($risk->id, $finding->audit_risk_id);

        $this->actingAs($this->auditor)->get(route('internal-audit.risks.show', $risk))->assertOk()->assertSee($e->number)->assertSee($finding->number);
        $this->actingAs($this->auditor)->get(route('internal-audit.findings.show', $finding))->assertOk()->assertSee($risk->number);
        $this->actingAs($this->auditor)->get(route('internal-audit.engagements.show', $e))->assertOk()->assertSee('Risks covered')->assertSee($risk->number);
    }

    public function test_working_papers_are_reviewed_by_someone_else_and_hold_back_the_report(): void
    {
        Notification::fake();
        Storage::fake('local');
        $e = $this->fieldwork();

        $this->actingAs($this->dirA)->post(route('internal-audit.engagements.papers.store', $e), ['title' => 'x', 'work_done' => 'y'])->assertForbidden();
        $this->actingAs($this->auditor2)->post(route('internal-audit.engagements.papers.store', $e), [
            'title' => 'Cash count, 3 December', 'work_done' => 'Counted the cash in the safe against the cash book.',
            'attachments' => [UploadedFile::fake()->create('count.pdf', 20, 'application/pdf')],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $paper = WorkingPaper::latest('id')->first();
        $this->assertSame('WP-01', $paper->reference);
        $this->assertCount(1, $paper->attachments);

        // The audited side never sees the papers
        $this->actingAs($this->dirA)->get(route('working-papers.show', $paper))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('internal-audit.engagements.show', $e))->assertOk()->assertDontSee('Cash count, 3 December');
        $this->actingAs($this->dirA)->get(route('working-papers.attachment', [$paper, $paper->attachments->first()]))->assertForbidden();
        $this->actingAs($this->ec)->get(route('working-papers.show', $paper))->assertOk();

        // The conclusion comes before the review
        $this->actingAs($this->auditor2)->post(route('working-papers.submit', $paper))->assertSessionHasErrors('conclusion');
        $this->actingAs($this->auditor2)->put(route('working-papers.update', $paper), [
            'title' => 'Cash count, 3 December', 'work_done' => 'Counted the cash.', 'results' => '₦12,000 short.', 'conclusion' => 'Control not working.',
        ])->assertSessionHasNoErrors();

        // The report waits for the papers
        $this->actingAs($this->auditor)->post(route('internal-audit.engagements.report', $e), ['report_summary' => 'Weak cash controls.'])->assertSessionHasErrors('report_summary');

        $this->actingAs($this->auditor2)->post(route('working-papers.submit', $paper))->assertSessionHasNoErrors();
        Notification::assertSentTo($this->auditor, OfficeNotice::class);
        $this->assertFalse(WorkingPaperAccess::canEdit($this->auditor2, $paper->fresh()), 'no changes while with the reviewer');

        $this->actingAs($this->auditor2)->post(route('working-papers.review', $paper), ['decision' => 'reviewed'])->assertForbidden();
        $this->actingAs($this->auditor)->post(route('working-papers.review', $paper), ['decision' => 'returned'])->assertSessionHasErrors('review_note');
        $this->actingAs($this->auditor)->post(route('working-papers.review', $paper), ['decision' => 'returned', 'review_note' => 'Attach the cash book page.'])->assertSessionHasNoErrors();
        $this->assertSame(PaperStatus::Returned, $paper->fresh()->status);
        $this->actingAs($this->auditor2)->post(route('working-papers.submit', $paper))->assertSessionHasNoErrors();
        $this->actingAs($this->head)->post(route('working-papers.review', $paper), ['decision' => 'reviewed'])->assertSessionHasNoErrors();
        $this->assertSame(PaperStatus::Reviewed, $paper->fresh()->status);
        $this->actingAs($this->auditor2)->put(route('working-papers.update', $paper), ['title' => 'Changed', 'work_done' => 'x'])->assertForbidden();

        $this->actingAs($this->auditor)->post(route('internal-audit.engagements.report', $e), ['report_summary' => 'Weak cash controls.'])->assertSessionHasNoErrors();
        $this->assertSame(EngagementStatus::Reported, $e->fresh()->status);
    }

    public function test_the_report_can_go_without_reviewed_papers_when_the_setting_is_off(): void
    {
        Setting::put('internal_audit_papers_reviewed', '0');
        $e = $this->fieldwork();
        $this->actingAs($this->auditor)->post(route('internal-audit.engagements.papers.store', $e), ['title' => 'Draft', 'work_done' => 'Begun.'])->assertSessionHasNoErrors();
        $this->actingAs($this->auditor)->post(route('internal-audit.engagements.report', $e), ['report_summary' => 'Done.'])->assertSessionHasNoErrors();
    }

    public function test_reminders_cover_reviews_due_and_mitigation_past_its_date(): void
    {
        $risk = $this->risk(['target_on' => '2026-12-31']);
        Notification::fake();
        $this->travelTo('2027-03-08 08:00'); // a Monday, after the review date and the target
        $this->artisan('internal-audit:reminders')->assertSuccessful();
        Notification::assertSentTo($this->head, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'due for review'));
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->detail, $risk->number));
    }
}
