<?php

namespace Tests\Feature\Reports;

use App\Enums\Rank;
use App\Models\Document;
use App\Support\Roles;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Documents\DocumentTestCase;

class ReportTest extends DocumentTestCase
{
    /** Runs $fn with the clock at $when. */
    private function at(string $when, callable $fn): mixed
    {
        Carbon::setTestNow(Carbon::parse($when));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_reports_cover_only_the_viewers_part_of_the_organisation(): void
    {
        $this->sent($this->staffA, $this->dirA, ['subject' => 'From A']);
        $this->sent($this->staffB, $this->dirB, ['subject' => 'From B']);

        $this->actingAs($this->staffA)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('reports.show', 'status'))->assertForbidden();
        $this->actingAs($this->hodA)->get(route('reports.index'))->assertForbidden();

        $this->actingAs($this->dirA)->get(route('reports.index'))->assertOk()->assertSee('Covering: <strong>DIRA</strong>', false);
        $this->actingAs($this->dirA)->get(route('reports.show', 'status'))->assertOk()->assertSee('DIRA')->assertDontSee('DIRB</td>', false);
        // A directorate outside the scope is ignored
        $this->actingAs($this->dirA)->get(route('reports.show', ['report' => 'status', 'directorate' => $this->b->id]))->assertDontSee('DIRB</td>', false);

        $this->actingAs($this->ed)->get(route('reports.show', 'status'))->assertSee('DIRA')->assertSee('DIRB');
        $this->actingAs($this->ec)->get(route('reports.index'))->assertSee('Whole organisation');
        $auditor = $this->userOfRank(Rank::Staff)->assignRole(Roles::AUDITOR);
        $this->actingAs($auditor)->get(route('reports.show', 'volumes'))->assertOk();
        $this->actingAs($this->ec)->get(route('reports.show', 'nonsense'))->assertNotFound();
    }

    public function test_documents_by_status_and_turnaround(): void
    {
        // Monday 09:00 sent; Tuesday 09:00 the Director forwards; Thursday 09:00 the ED closes it
        $doc = $this->at('2026-11-02 09:00', fn () => $this->sent($this->staffA, $this->dirA));
        $this->at('2026-11-03 09:00', fn () => $this->flow()->forward($doc->fresh(), $this->dirA, $this->dirA, $this->ed, 'For your attention.'));
        $this->at('2026-11-05 09:00', fn () => $this->flow()->close($doc->fresh(), $this->ed, $this->ed, 'Noted.'));
        $this->at('2026-11-04 10:00', fn () => $this->sent($this->staffA2, $this->dirA, ['subject' => 'Still moving']));

        $period = ['from' => '2026-11-01', 'to' => '2026-11-30'];
        $status = $this->actingAs($this->ec)->get(route('reports.show', ['report' => 'status'] + $period))->assertOk();
        $status->assertSeeInOrder(['DIRA', '1', '0', '1', '0', '2']);

        $t = $this->actingAs($this->ec)->get(route('reports.show', ['report' => 'turnaround'] + $period))->assertOk();
        // Sent Monday 09:00, closed Thursday 09:00: 3.0 working days
        $t->assertSeeInOrder(['From sending to completion', 'DIRA', '1', '3.0 d']);
        // Director A took a day; the ED two
        $t->assertSeeInOrder(['Time each officer takes to act', 'The ED', '1', '1', '2.0 d']);
        $t->assertSeeInOrder(['Director A', 'DIRA', '2', '1', '1.0 d']);
    }

    public function test_overdue_items_hide_confidential_subjects(): void
    {
        $this->at(now()->subDays(20)->toDateTimeString(), function () {
            $this->sent($this->staffA, $this->dirA, ['subject' => 'Old memo']);
            $this->sent($this->dirA, $this->ed, ['subject' => 'Secret matter', 'is_confidential' => true]);
        });

        $this->actingAs($this->ed)->get(route('reports.show', 'overdue'))->assertOk()
            ->assertSee('Old memo')->assertDontSee('Secret matter')->assertSee('Confidential');
        $this->actingAs($this->ec)->get(route('reports.show', 'overdue'))->assertSee('Secret matter');
    }

    public function test_volumes_and_exports(): void
    {
        $this->sent($this->staffA, $this->dirA);
        $this->sent($this->staffA, $this->dirA, ['type' => 'report', 'subject' => 'Monthly report']);

        $this->actingAs($this->ec)->get(route('reports.show', 'volumes'))->assertOk()
            ->assertSee(now()->format('M Y'))->assertSee('Memo')->assertSee('Report')->assertSee('Circulars');

        $csv = $this->actingAs($this->ec)->get(route('reports.show', ['report' => 'volumes', 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Correspondence volumes', $csv);
        $this->assertStringContainsString('Per month', $csv);

        $pdf = $this->actingAs($this->ec)->get(route('reports.show', ['report' => 'status', 'export' => 'pdf']))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertSame(2, Activity::where('log_name', 'reports')->where('event', 'export')->count());

        // Narrowed by kind of document
        $this->actingAs($this->ec)->get(route('reports.show', ['report' => 'volumes', 'type' => 'report']))->assertSee('Report only');
        $this->assertSame(2, Document::count());
    }
}
