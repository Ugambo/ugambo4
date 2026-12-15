<?php

namespace Tests\Feature\Planning;

use App\Enums\ActivityStatus;
use App\Enums\DataRequestStatus;
use App\Enums\PlanStatus;
use App\Enums\Rank;
use App\Models\AnnualPlan;
use App\Models\DataRequest;
use App\Models\Directorate;
use App\Models\PlanActivity;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/** A unit PRSD stands in for Planning, Research & Statistics: its Director and a planning officer. */
class PlanningTest extends DocumentTestCase
{
    private Directorate $prsd;

    private User $head;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        config(['eoffice.planning_department' => 'PRSD']);
        $this->prsd = Directorate::factory()->create(['name' => 'Planning, Research & Statistics', 'abbreviation' => 'PRSD']);
        $this->head = $this->userOfRank(Rank::Director, ['name' => 'Director PRS', 'directorate_id' => $this->prsd->id]);
        $this->prsd->update(['head_user_id' => $this->head->id]);
        $this->officer = $this->userOfRank(Rank::Staff, ['name' => 'Planning Officer', 'directorate_id' => $this->prsd->id])->assignRole(Roles::PLANNING_OFFICER);
    }

    /** A plan with one activity of Directorate A, sent and decided by the EC. */
    private function plan(int $year = 2027, bool $approve = false): AnnualPlan
    {
        $this->actingAs($this->officer)->post(route('planning.plans.store'), ['year' => $year, 'title' => 'Annual plan '.$year, 'summary' => 'More revenue.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $plan = AnnualPlan::where('year', $year)->sole();
        $this->actingAs($this->officer)->post(route('planning.activities.store', $plan), [
            'directorate_id' => $this->a->id, 'objective' => 'Widen the tax net', 'title' => 'Register employers', 'indicator' => 'Employers registered',
            'target' => '400', 'starts_quarter' => 1, 'ends_quarter' => 4, 'budget' => 5_000_000,
        ])->assertSessionHasNoErrors();
        if ($approve) {
            $this->actingAs($this->officer)->post(route('planning.plans.submit', $plan))->assertSessionHasNoErrors();
            $this->actingAs($this->ec)->post(route('planning.plans.decide', $plan), ['decision' => 'approve'])->assertSessionHasNoErrors();
        }

        return $plan->fresh();
    }

    public function test_who_sees_the_plan_the_figures_and_the_reports(): void
    {
        $plan = $this->plan(2026, approve: true);
        foreach ([$this->officer, $this->head, $this->ec, $this->ed] as $user) {
            $this->actingAs($user)->get(route('planning.plans.show', $plan))->assertOk()->assertSee('Register employers');
            $this->actingAs($user)->get(route('planning.reports'))->assertOk();
        }
        // The head of a unit sees its own activities; the index takes them to this year's plan
        $this->actingAs($this->dirA)->get(route('planning.plans.index'))->assertRedirect(route('planning.plans.show', $plan));
        $this->actingAs($this->dirA)->get(route('planning.plans.show', $plan))->assertOk()->assertSee('Register employers');
        $this->actingAs($this->dirB)->get(route('planning.plans.show', $plan))->assertOk()->assertDontSee('Register employers');
        $this->actingAs($this->dirA)->get(route('planning.reports'))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('planning.plans.pdf', $plan))->assertForbidden();
        foreach ([$this->staffA, $this->hr] as $user) {
            $this->actingAs($user)->get(route('planning.plans.index'))->assertForbidden();
            $this->actingAs($user)->get(route('planning.plans.show', $plan))->assertForbidden();
        }
        // Figures for the EC: the EC, EDs and Planning (its Director included)
        foreach ([$this->ec, $this->ed, $this->officer, $this->head] as $user) {
            $this->actingAs($user)->get(route('figures'))->assertOk();
        }
        foreach ([$this->dirA, $this->staffA] as $user) {
            $this->actingAs($user)->get(route('figures'))->assertForbidden();
        }
    }

    public function test_the_plan_goes_to_the_ec_and_unit_heads_report_progress(): void
    {
        Notification::fake();
        $plan = $this->plan(2027);
        $this->assertSame(PlanStatus::Draft, $plan->status);
        $this->actingAs($this->dirA)->post(route('planning.plans.submit', $plan))->assertForbidden();
        $this->actingAs($this->officer)->post(route('planning.plans.submit', $plan))->assertSessionHasNoErrors();
        Notification::assertSentTo($this->ec, OfficeNotice::class, fn ($n) => $n->headline === 'Annual plan for approval');

        // Only the EC decides; a return says what is to change
        $this->actingAs($this->ed)->post(route('planning.plans.decide', $plan), ['decision' => 'approve'])->assertSessionHasErrors('decision');
        $this->actingAs($this->ec)->post(route('planning.plans.decide', $plan), ['decision' => 'return'])->assertSessionHasErrors('decision_note');
        $this->actingAs($this->ec)->post(route('planning.plans.decide', $plan), ['decision' => 'return', 'decision_note' => 'Add the ICT work.'])->assertSessionHasNoErrors();
        $this->assertSame(PlanStatus::Returned, $plan->fresh()->status);

        // Changed and sent again, then approved: the head of the unit hears of it
        $this->actingAs($this->officer)->put(route('planning.plans.update', $plan), ['title' => 'Annual plan 2027', 'summary' => 'With ICT.'])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('planning.plans.submit', $plan))->assertSessionHasNoErrors();
        $this->actingAs($this->ec)->post(route('planning.plans.decide', $plan), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(PlanStatus::Approved, $plan->fresh()->status);
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => $n->headline === 'Annual plan approved');

        // An approved plan is not changed
        $activity = PlanActivity::sole();
        $this->actingAs($this->officer)->delete(route('planning.activities.destroy', $activity))->assertSessionHasErrors('title');

        // Progress: the head of the unit (or Planning), not another unit nor staff
        $report = ['quarter' => 1, 'status' => 'at_risk', 'progress' => 20, 'note' => 'Slow start.'];
        $this->actingAs($this->dirB)->post(route('planning.activities.progress', $activity), $report)->assertSessionHasErrors('note');
        $this->actingAs($this->staffA)->post(route('planning.activities.progress', $activity), $report)->assertForbidden();
        $this->actingAs($this->dirA)->post(route('planning.activities.progress', $activity), $report)->assertSessionHasNoErrors();
        $activity->refresh();
        $this->assertSame(ActivityStatus::AtRisk, $activity->status);
        $this->assertSame(20, $activity->progress);
        $this->actingAs($this->dirA)->post(route('planning.activities.progress', $activity), ['quarter' => 2, 'status' => 'done', 'progress' => 60, 'note' => 'Finished early.'])->assertSessionHasNoErrors();
        $this->assertSame(100, $activity->fresh()->progress);
        $this->actingAs($this->dirA)->post(route('planning.activities.progress', $activity), $report)->assertSessionHasErrors('note'); // closed

        $pdf = $this->actingAs($this->ec)->get(route('planning.plans.pdf', $plan));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertNoticeLinksBuild();
    }

    public function test_a_unit_asks_for_data_and_planning_sends_it(): void
    {
        Notification::fake();
        $this->actingAs($this->staffA)->get(route('planning.requests.create'))->assertOk();
        $this->actingAs($this->staffA)->post(route('planning.requests.store'), [
            'source' => 'external', 'subject' => 'PAYE by sector', 'details' => 'Last three years.', 'purpose' => 'Planning',
        ])->assertSessionHasErrors('source'); // only Planning logs requests from outside
        $this->actingAs($this->staffA)->post(route('planning.requests.store'), ['subject' => 'PAYE by sector', 'details' => 'Last three years.', 'purpose' => 'Planning'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $r = DataRequest::sole();
        $this->assertStringContainsString('/PRSD/DR/2026/0001', $r->number);
        $this->assertSame($this->a->id, $r->directorate_id);
        $this->assertSame('2026-12-14', $r->needed_by->toDateString()); // five working days
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => $n->headline === 'New request for data');

        $this->actingAs($this->staffA)->get(route('planning.requests.show', $r))->assertOk();
        $this->actingAs($this->staffB)->get(route('planning.requests.show', $r))->assertForbidden();
        $this->actingAs($this->staffA)->post(route('planning.requests.assign', $r), ['assigned_to' => $this->officer->id])->assertForbidden();

        $this->actingAs($this->officer)->post(route('planning.requests.assign', $r), ['assigned_to' => $this->staffB->id])->assertSessionHasErrors('assigned_to');
        $this->actingAs($this->officer)->post(route('planning.requests.assign', $r), ['assigned_to' => $this->officer->id])->assertSessionHasNoErrors();
        $this->assertSame(DataRequestStatus::InProgress, $r->fresh()->status);
        $this->actingAs($this->officer)->post(route('planning.requests.close', $r), ['outcome' => 'sent', 'response' => 'Table attached.'])->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame(DataRequestStatus::Sent, $r->status);
        $this->assertNotNull($r->closed_at);
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => $n->headline === 'The data you asked for');
        $this->actingAs($this->officer)->post(route('planning.requests.close', $r), ['outcome' => 'declined', 'response' => 'No.'])->assertSessionHasErrors('response');
        $this->assertNoticeLinksBuild();
    }

    public function test_data_for_outside_the_service_is_released_only_with_approval(): void
    {
        Notification::fake();
        $this->actingAs($this->officer)->post(route('planning.requests.store'), [
            'source' => 'external', 'requester_name' => 'The Permanent Secretary', 'organisation' => 'Ministry of Budget', 'contact' => 'Their letter',
            'subject' => 'IGR by month', 'details' => 'This year and last.', 'purpose' => 'Statistical yearbook',
        ])->assertSessionHasNoErrors();
        $r = DataRequest::sole();
        $this->assertTrue($r->isExternal());
        $this->assertNull($r->requested_by);

        // Not sent before approval
        $this->actingAs($this->officer)->post(route('planning.requests.close', $r), ['outcome' => 'sent', 'response' => 'Tables.'])->assertSessionHasErrors('response');
        $this->actingAs($this->officer)->post(route('planning.requests.submit', $r), ['note' => 'Figures by taxpayer left out.'])->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame(DataRequestStatus::AwaitingApproval, $r->status);
        $this->assertSame($this->head->id, $r->approver_id); // the Director of PRS, by default
        Notification::assertSentTo($this->head, OfficeNotice::class, fn ($n) => $n->headline === 'Data to release: your approval');

        $this->actingAs($this->ec)->post(route('planning.requests.decide', $r), ['decision' => 'approve'])->assertSessionHasErrors('decision');
        $this->actingAs($this->head)->post(route('planning.requests.decide', $r), ['decision' => 'refuse'])->assertSessionHasErrors('note');
        $this->actingAs($this->head)->post(route('planning.requests.decide', $r), ['decision' => 'approve', 'note' => 'Totals only.'])->assertSessionHasNoErrors();
        $this->assertSame(DataRequestStatus::Approved, $r->fresh()->status);
        $this->actingAs($this->officer)->post(route('planning.requests.close', $r), ['outcome' => 'sent', 'response' => 'Tables sent by letter.'])->assertSessionHasNoErrors();
        $this->assertSame(DataRequestStatus::Sent, $r->fresh()->status);

        // A setting makes the EC the approver
        Setting::put('data_release_approver', 'ec');
        $this->actingAs($this->officer)->post(route('planning.requests.store'), [
            'source' => 'external', 'organisation' => 'A newspaper', 'subject' => 'Tax paid by named businesses', 'details' => 'Ten largest.',
        ])->assertSessionHasNoErrors();
        $r2 = DataRequest::latest('id')->first();
        $this->actingAs($this->officer)->post(route('planning.requests.submit', $r2))->assertSessionHasNoErrors();
        $this->assertSame($this->ec->id, $r2->fresh()->approver_id);
        $this->actingAs($this->ec)->get(route('planning.requests.index', ['status' => 'mine']))->assertOk()->assertSee('Tax paid by named businesses');
        $this->assertNoticeLinksBuild();
    }

    public function test_figures_for_the_ec_and_the_reports_export(): void
    {
        $this->plan(2026, approve: true);
        $this->actingAs($this->ec)->get(route('figures'))->assertOk()->assertSee('November 2026');
        $this->actingAs($this->ec)->get(route('figures', ['month' => '2026-06']))->assertOk()->assertSee('June 2026');
        $this->actingAs($this->ec)->get(route('figures', ['month' => '2026-13']))->assertSessionHasErrors('month');
        $csv = $this->actingAs($this->ec)->get(route('figures', ['export' => 'csv']));
        $csv->assertOk();
        $this->assertStringContainsString('Headline figures', $csv->streamedContent());
        $this->actingAs($this->ec)->get(route('figures', ['export' => 'pdf']))->assertOk();

        foreach (['plan', 'progress', 'data-requests'] as $report) {
            $this->actingAs($this->officer)->get(route('planning.reports', $report))->assertOk();
            $this->actingAs($this->officer)->get(route('planning.reports', ['report' => $report, 'export' => 'csv']))->assertOk();
        }
        $this->actingAs($this->officer)->get(route('planning.reports', 'plan'))->assertSee('Register employers');
    }

    public function test_reminders_for_quarterly_reports_and_requests_for_data(): void
    {
        $plan = $this->plan(2026, approve: true);
        $this->actingAs($this->staffA)->post(route('planning.requests.store'), ['subject' => 'PAYE by sector', 'details' => 'Last three years.', 'needed_by' => '2026-12-31']);

        Notification::fake();
        $this->travelTo('2027-01-01 09:00'); // a Friday: the first weekday of the quarter
        $this->artisan('planning:reminders')->assertSuccessful();
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => $n->headline === 'Report progress on the annual plan' && str_contains($n->detail, 'Q4'));
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => $n->headline === 'Requests for data due');
        Notification::assertNotSentTo($this->dirB, OfficeNotice::class);
        $this->assertNoticeLinksBuild();

        // Once the unit has reported, no reminder
        $this->travelTo('2027-01-04 09:00');
        $this->actingAs($this->dirA)->post(route('planning.activities.progress', PlanActivity::sole()), ['quarter' => 4, 'status' => 'done', 'progress' => 100, 'note' => 'Done.']);
        Notification::fake();
        $this->travelTo('2027-01-11 09:00'); // the last day allowed: ten days, moved past the weekend
        $this->artisan('planning:reminders')->assertSuccessful();
        Notification::assertNotSentTo($this->dirA, OfficeNotice::class, fn ($n) => $n->headline === 'Report progress on the annual plan');
        $this->assertSame(PlanStatus::Approved, $plan->fresh()->status);
    }
}
