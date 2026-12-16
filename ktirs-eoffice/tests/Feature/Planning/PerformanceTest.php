<?php

namespace Tests\Feature\Planning;

use App\Enums\Rank;
use App\Enums\ReturnStatus;
use App\Models\Directorate;
use App\Models\PlanningKpi;
use App\Models\ResearchProject;
use App\Models\RevenueCentre;
use App\Models\RevenueForecast;
use App\Models\RevenueReturn;
use App\Models\Setting;
use App\Models\TaxHead;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Documents\DocumentTestCase;

/** Key performance indicators, research projects and revenue forecasts of Planning, Research & Statistics. */
class PerformanceTest extends DocumentTestCase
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

    private function kpi(array $overrides = []): PlanningKpi
    {
        $this->actingAs($this->officer)->post(route('planning.kpis.store'), $overrides + [
            'name' => 'Returns accepted by the 10th', 'category' => 'compliance', 'directorate_id' => $this->a->id, 'measure' => 'percent',
            'baseline' => 70, 'target' => 90, 'higher_is_better' => 1, 'frequency' => 'monthly', 'starts_on' => '2026-09-01',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return PlanningKpi::latest('id')->first();
    }

    public function test_indicators_are_read_by_the_unit_and_scored_against_target(): void
    {
        Notification::fake();
        $kpi = $this->kpi();
        $this->assertSame('KPI-001', $kpi->code);
        // Sep, Oct, Nov have ended; December has not
        $this->assertSame(['2026-11', '2026-10', '2026-09'], array_column($kpi->endedPeriods(), 0));

        // The head of Directorate A records; others outside cannot
        $this->actingAs($this->staffB)->post(route('planning.kpis.record', $kpi), ['period' => '2026-11', 'actual' => 95])->assertForbidden();
        $this->actingAs($this->dirB)->get(route('planning.kpis.show', $kpi))->assertForbidden();
        $this->actingAs($this->dirA)->post(route('planning.kpis.record', $kpi), ['period' => '2026-12', 'actual' => 95])->assertSessionHasErrors('period');
        $this->actingAs($this->dirA)->post(route('planning.kpis.record', $kpi), ['period' => '2026-11', 'actual' => 95])->assertSessionHasNoErrors();
        $this->actingAs($this->dirA)->post(route('planning.kpis.record', $kpi), ['period' => '2026-10', 'actual' => 70, 'note' => 'Network down'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => $n->headline === 'Indicator below target');

        $kpi->refresh()->load('readings');
        $this->assertSame(105.6, $kpi->achievement(95, 90));
        $this->assertSame('good', PlanningKpi::tone(105.6));
        $this->assertSame('warn', PlanningKpi::tone(92));
        $this->assertSame('bad', PlanningKpi::tone(77.8));
        $this->assertSame(['2026-09'], array_column($kpi->missingPeriods(), 0));

        // Correcting keeps the target of the period even after the target changes
        $kpi->update(['target' => 95]);
        $this->actingAs($this->dirA)->post(route('planning.kpis.record', $kpi), ['period' => '2026-11', 'actual' => 96])->assertSessionHasNoErrors();
        $this->assertSame('90.00', (string) $kpi->readings()->where('period', '2026-11')->value('target'));

        // Lower is better: days taken
        $days = $this->kpi(['name' => 'Days to answer a request for data', 'measure' => 'days', 'target' => 5, 'higher_is_better' => 0, 'directorate_id' => '', 'reporter_id' => $this->officer->id]);
        $this->assertSame(50.0, $days->achievement(10, 5));
        $this->assertSame('3 days', $days->format(3));

        $this->actingAs($this->dirA)->get(route('planning.kpis.index'))->assertOk()->assertSee('Returns accepted by the 10th')->assertDontSee('Days to answer');
        $this->actingAs($this->officer)->get(route('planning.kpis.index'))->assertOk()->assertSee('Days to answer')->assertSee('Readings to record');
        $this->actingAs($this->dirA)->get(route('planning.kpis.show', $kpi))->assertOk()->assertSee('Network down')->assertSee('Record a reading');
        $this->actingAs($this->staffA)->get(route('planning.kpis.index'))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('planning.kpis.create'))->assertForbidden();

        // Reminders: September was due on 10 October, so it is late; Monday tells the head of A and PRS
        Notification::fake();
        $this->artisan('planning:reminders')->assertSuccessful();
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => $n->headline === 'Indicator readings to record' && str_contains($n->detail, 'KPI-001 Sep 2026'));
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => $n->headline === 'Indicator readings late');
    }

    public function test_research_runs_from_proposal_to_accepted_report(): void
    {
        Notification::fake();
        Storage::fake('local');
        $this->actingAs($this->officer)->post(route('planning.research.store'), [
            'title' => 'Why market traders do not file', 'kind' => 'compliance_study', 'directorate_id' => $this->a->id, 'objectives' => 'Find the reasons.',
            'lead_id' => $this->officer->id, 'team_ids' => [$this->staffA->id, $this->officer->id], 'starts_on' => '2026-12-01', 'ends_on' => '2027-02-28',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $project = ResearchProject::sole();
        $this->assertSame('proposed', $project->status);
        $this->assertSame([$this->staffA->id], $project->team_ids);
        Notification::assertSentTo($this->head, OfficeNotice::class, fn ($n) => $n->headline === 'Research proposal for approval');

        // Only the approver decides; a refusal needs a reason
        $this->actingAs($this->officer)->post(route('planning.research.decide', $project), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->head)->post(route('planning.research.decide', $project), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->actingAs($this->head)->post(route('planning.research.decide', $project), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('planning.research.start', $project))->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $project->fresh()->status);

        // A team member sees it; another unit does not
        $this->actingAs($this->staffA)->get(route('planning.research.show', $project))->assertOk()->assertSee('Why market traders');
        $this->actingAs($this->staffB)->get(route('planning.research.show', $project))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('planning.research.index'))->assertOk()->assertSee('Why market traders');

        // The report needs a paper; the lead sends it; it can be returned and sent again
        $this->actingAs($this->officer)->post(route('planning.research.report', $project), ['findings' => 'Fear of tax.', 'recommendations' => 'Sensitise.'])->assertSessionHasErrors('attachments');
        $file = UploadedFile::fake()->create('report.pdf', 50, 'application/pdf');
        $this->actingAs($this->officer)->post(route('planning.research.report', $project), ['findings' => 'Fear of tax.', 'recommendations' => 'Sensitise.', 'attachments' => [$file]])->assertSessionHasNoErrors();
        $this->actingAs($this->head)->post(route('planning.research.review', $project), ['decision' => 'return', 'note' => 'Add the survey numbers.'])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $project->fresh()->status);
        $this->actingAs($this->officer)->post(route('planning.research.report', $project), ['findings' => 'Fear of tax; 62% unaware.', 'recommendations' => 'Sensitise.'])->assertSessionHasNoErrors();
        Notification::fake();
        $this->actingAs($this->head)->post(route('planning.research.review', $project), ['decision' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $project->fresh()->status);
        Notification::assertSentTo([$this->ec, $this->ed, $this->dirA], OfficeNotice::class, fn ($n) => $n->headline === 'Research findings available');
        $this->actingAs($this->ec)->get(route('planning.research.show', $project))->assertOk()->assertSee('62% unaware')->assertSee('report.pdf');

        // The Director's own proposal goes to the EC; with the setting, every proposal does
        $this->actingAs($this->head)->post(route('planning.research.store'), ['title' => 'Head study', 'kind' => 'other', 'objectives' => 'x', 'lead_id' => $this->head->id])->assertSessionHasNoErrors();
        $own = ResearchProject::where('title', 'Head study')->sole();
        $this->actingAs($this->head)->post(route('planning.research.decide', $own), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->ec)->post(route('planning.research.decide', $own), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($this->head)->post(route('planning.research.cancel', $own), ['reason' => 'No funds'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $own->fresh()->status);
    }

    public function test_forecast_starts_from_last_years_collections_and_is_approved_by_the_ec(): void
    {
        Notification::fake();
        $paye = TaxHead::create(['code' => 'PAYE', 'name' => 'PAYE', 'category' => 'tax', 'sort_order' => 1, 'is_active' => true]);
        $da = TaxHead::create(['code' => 'DA', 'name' => 'Direct assessment', 'category' => 'tax', 'sort_order' => 2, 'is_active' => true]);
        $centre = RevenueCentre::create(['code' => 'HQ', 'name' => 'Headquarters', 'directorate_id' => $this->a->id, 'is_active' => true]);
        foreach ([[2025, 6, 1_000_000, 500_000], [2026, 3, 300_000, 100_000]] as [$year, $month, $p, $d]) {
            $r = RevenueReturn::create(['reference' => "R-$year", 'revenue_centre_id' => $centre->id, 'year' => $year, 'month' => $month, 'status' => ReturnStatus::Accepted->value, 'total_collected' => $p + $d, 'total_banked' => $p + $d, 'prepared_by' => $this->staffA->id]);
            $r->lines()->createMany([['tax_head_id' => $paye->id, 'collected' => $p, 'banked' => $p], ['tax_head_id' => $da->id, 'collected' => $d, 'banked' => $d]]);
        }

        $this->actingAs($this->officer)->post(route('planning.forecasts.store'), ['year' => 2026, 'title' => 'Forecast 2026', 'method' => 'growth', 'assumptions' => 'Steady economy.', 'growth' => 20])
            ->assertSessionHasNoErrors();
        $f = RevenueForecast::sole();
        $line = $f->lines->firstWhere('tax_head_id', $paye->id);
        $this->assertSame(['1000000.00', '1080000.00', '1200000.00', '1320000.00'], [(string) $line->base_amount, (string) $line->low, (string) $line->expected, (string) $line->high]);

        // Lines are edited while a draft; low cannot pass the expected
        $lines = $f->lines->mapWithKeys(fn ($l) => [$l->id => ['low' => $l->low, 'expected' => $l->expected, 'high' => $l->high]])->all();
        $bad = $lines;
        $bad[$line->id]['low'] = 2_000_000;
        $this->actingAs($this->officer)->put(route('planning.forecasts.update', $f), ['title' => 'Forecast 2026', 'method' => 'growth', 'assumptions' => 'Steady.', 'lines' => $bad])->assertSessionHasErrors();
        $lines[$line->id]['note'] = 'New employers';
        $this->actingAs($this->officer)->put(route('planning.forecasts.update', $f), ['title' => 'Forecast 2026', 'method' => 'growth', 'assumptions' => 'Steady.', 'lines' => $lines])->assertSessionHasNoErrors();

        $this->actingAs($this->officer)->post(route('planning.forecasts.submit', $f))->assertSessionHasNoErrors();
        Notification::assertSentTo($this->ec, OfficeNotice::class, fn ($n) => $n->headline === 'Revenue forecast for approval');
        $this->actingAs($this->officer)->put(route('planning.forecasts.update', $f), ['title' => 'X', 'method' => 'growth', 'assumptions' => 'X', 'lines' => $lines])->assertSessionHasErrors('title');
        $this->actingAs($this->head)->post(route('planning.forecasts.decide', $f), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->ec)->post(route('planning.forecasts.decide', $f), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $f->fresh()->status);

        // A second approved forecast for the year replaces the first
        Setting::put('planning_forecast_approver', 'head');
        $this->actingAs($this->officer)->post(route('planning.forecasts.store'), ['year' => 2026, 'title' => 'Revised 2026', 'method' => 'expert', 'assumptions' => 'Lower.'])->assertSessionHasNoErrors();
        $g = RevenueForecast::where('title', 'Revised 2026')->sole();
        $this->assertSame(1_500_000.0, (float) $g->lines()->sum('expected')); // no growth: last year's figures
        $g->lines()->update(['low' => 0, 'expected' => 0, 'high' => 0]);
        $this->actingAs($this->officer)->post(route('planning.forecasts.submit', $g))->assertSessionHasErrors('status');
        $g->lines()->update(['low' => 100, 'expected' => 200, 'high' => 300]);
        $this->actingAs($this->officer)->post(route('planning.forecasts.submit', $g))->assertSessionHasNoErrors();
        $this->actingAs($this->head)->post(route('planning.forecasts.decide', $g), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('superseded', $f->fresh()->status);

        // The show page compares with collections so far: three months of 2026
        $this->actingAs($this->ec)->get(route('planning.forecasts.show', $f))->assertOk()->assertSee('Against plan')->assertSee('400,000')->assertSee('New employers');
        $this->actingAs($this->dirA)->get(route('planning.forecasts.show', $f))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('planning.forecasts.index'))->assertForbidden();

        // Next year's, made before this year ends: this year's three months run to twelve
        $this->actingAs($this->officer)->post(route('planning.forecasts.store'), ['year' => 2027, 'title' => 'Forecast 2027', 'method' => 'growth', 'assumptions' => 'x', 'growth' => 0])->assertSessionHasNoErrors();
        $this->assertSame('1200000.00', (string) RevenueForecast::where('year', 2027)->sole()->lines->firstWhere('tax_head_id', $paye->id)->base_amount);
    }
}
