<?php

namespace Tests\Feature\Work;

use App\Models\Delegation;
use App\Models\Directive;
use App\Models\DirectiveAssignment;
use App\Models\Task;
use App\Notifications\OfficeNotice;
use App\Services\Work\DirectiveService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Directives go down the structure; each officer's part is acknowledged, worked, reported done with evidence and
 * accepted or returned; the directive completes when every part is accepted.
 */
class DirectivesTest extends DocumentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        Notification::fake();
        Storage::fake('local');
    }

    private function issue($as, $issuer, array $to, array $extra = [])
    {
        return $this->actingAs($as)->post(route('directives.store'), $extra + [
            'issued_by' => $issuer->id, 'subject' => 'Revenue drive', 'instruction' => 'Visit the ten largest defaulters.',
            'urgency' => 'normal', 'due_on' => '2026-12-18', 'to' => collect($to)->pluck('id')->all(),
        ]);
    }

    public function test_who_may_direct_whom(): void
    {
        // A Director directs their department; not another department
        $this->issue($this->dirA, $this->dirA, [$this->staffA, $this->hodA])->assertRedirect();
        $this->assertSame(2, Directive::first()->assignments()->count());
        $this->issue($this->dirA, $this->dirA, [$this->staffB])->assertSessionHasErrors();
        // A head directs their unit only
        $this->issue($this->hodA, $this->hodA, [$this->staffA2])->assertSessionHasErrors();
        // Plain staff do not issue directives
        $this->actingAs($this->staffA)->get(route('directives.create'))->assertForbidden();
        // The EC directs anyone
        $this->issue($this->ec, $this->ec, [$this->dirB, $this->staffA])->assertRedirect();
        $this->assertStringStartsWith('KTIRS/EC/DIR/2026/', Directive::latest('id')->first()->number);
        Notification::assertSentTo($this->dirB, OfficeNotice::class);
        // The due date cannot be in the past
        $this->issue($this->ec, $this->ec, [$this->staffB], ['due_on' => '2026-12-01'])->assertSessionHasErrors('due_on');
    }

    public function test_a_pa_issues_in_the_principals_name(): void
    {
        Delegation::create(['principal_id' => $this->dirA->id, 'delegate_id' => $this->staffA2->id, 'starts_on' => today(), 'is_active' => true]);
        $this->actingAs($this->staffA2)->get(route('directives.create'))->assertOk()->assertSee('Director A');
        $this->issue($this->staffA2, $this->dirA, [$this->staffA])->assertRedirect();
        $d = Directive::first();
        $this->assertSame($this->dirA->id, $d->issued_by);
        $this->assertSame($this->staffA2->id, $d->recorded_by);
        // Without the delegation, no
        $this->issue($this->staffB, $this->dirA, [$this->staffA])->assertForbidden();
    }

    public function test_the_whole_flow_report_return_accept_complete(): void
    {
        $this->issue($this->dirA, $this->dirA, [$this->staffA, $this->hodA]);
        $d = Directive::first();
        $partA = $d->assignments()->where('user_id', $this->staffA->id)->first();
        $partH = $d->assignments()->where('user_id', $this->hodA->id)->first();

        // Outsiders cannot see it
        $this->actingAs($this->staffB)->get(route('directives.show', $d))->assertForbidden();
        // Opening it acknowledges it
        $this->actingAs($this->staffA)->get(route('directives.show', $d))->assertOk()->assertSee('Your part')->assertSee('Visit the ten largest defaulters.');
        $this->assertSame('acknowledged', $partA->fresh()->status->value);
        // Progress, then done with evidence
        $this->post(route('directives.parts.report', $partA), ['progress' => 40, 'note' => 'Four visited.'])->assertRedirect();
        $this->assertSame(40, $partA->fresh()->progress);
        $this->post(route('directives.parts.report', $partA), ['done' => 1, 'note' => ''])->assertSessionHasErrors('note');
        $this->post(route('directives.parts.report', $partA), ['done' => 1, 'note' => 'All ten visited.',
            'evidence' => [UploadedFile::fake()->create('plans.pdf', 20, 'application/pdf')]])->assertRedirect();
        $this->assertSame('submitted', $partA->fresh()->status->value);
        Notification::assertSentTo($this->dirA, OfficeNotice::class);
        // Only the issuer reviews; returning needs a reason
        $this->actingAs($this->hodA)->post(route('directives.parts.review', $partA), ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('directives.parts.review', $partA), ['decision' => 'return'])->assertSessionHasErrors('note');
        $this->post(route('directives.parts.review', $partA), ['decision' => 'return', 'note' => 'Attach the schedule.'])->assertRedirect();
        $this->assertSame('in_progress', $partA->fresh()->status->value);
        $this->actingAs($this->staffA)->post(route('directives.parts.report', $partA), ['done' => 1, 'note' => 'Schedule attached.'])->assertRedirect();
        $this->actingAs($this->dirA)->post(route('directives.parts.review', $partA), ['decision' => 'accept'])->assertRedirect();
        $this->assertSame('completed', $partA->fresh()->status->value);
        $this->assertSame('open', $d->fresh()->status->value);
        // The second part done and accepted: the directive is completed
        $this->actingAs($this->hodA)->post(route('directives.parts.report', $partH), ['done' => 1, 'note' => 'Done.']);
        $this->actingAs($this->dirA)->post(route('directives.parts.review', $partH), ['decision' => 'accept']);
        $this->assertSame('completed', $d->fresh()->status->value);
        // The evidence downloads for those who see it, not others
        $paper = $d->updates()->where('kind', 'submitted')->first()->attachments()->first();
        $this->actingAs($this->dirA)->get(route('directives.paper', [$d, $paper]))->assertOk();
        $this->actingAs($this->staffB)->get(route('directives.paper', [$d, $paper]))->assertForbidden();
        // History shows on the page
        $this->actingAs($this->dirA)->get(route('directives.show', $d))->assertOk()->assertSee('Attach the schedule.')->assertSee('plans.pdf');
    }

    public function test_issuer_adds_officers_changes_the_date_and_closes(): void
    {
        $this->issue($this->dirA, $this->dirA, [$this->staffA]);
        $d = Directive::first();
        $this->actingAs($this->staffA)->post(route('directives.officers', $d), ['to' => [$this->staffA2->id]])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('directives.officers', $d), ['to' => [$this->staffA2->id]])->assertRedirect();
        $this->assertSame(2, $d->assignments()->count());
        Notification::assertSentTo($this->staffA2, OfficeNotice::class);
        $this->post(route('directives.due', $d), ['due_on' => '2026-12-22'])->assertRedirect();
        $this->assertSame('2026-12-22', $d->fresh()->due_on->toDateString());
        $this->post(route('directives.close', $d), ['action' => 'withdraw', 'closing_note' => 'Overtaken by events.'])->assertRedirect();
        $this->assertSame('withdrawn', $d->fresh()->status->value);
        $this->actingAs($this->staffA)->post(route('directives.parts.report', $d->assignments()->first()), ['progress' => 10])->assertSessionHasErrors();
    }

    public function test_a_part_passed_on_as_a_task(): void
    {
        $this->issue($this->ec, $this->ec, [$this->dirA]);
        $part = DirectiveAssignment::first();
        $this->actingAs($this->dirA)->get(route('directives.show', $part->directive))->assertOk();
        $this->assertSame('acknowledged', $part->fresh()->status->value);
        // Not to someone outside their department
        $this->actingAs($this->dirA)->post(route('directives.parts.task', $part), ['assigned_to' => $this->staffB->id, 'title' => 'Help'])->assertSessionHasErrors();
        $this->post(route('directives.parts.task', $part), ['assigned_to' => $this->staffA->id, 'title' => 'List the defaulters', 'due_on' => '2026-12-14'])->assertRedirect();
        $task = Task::first();
        $this->assertSame($part->id, $task->directive_assignment_id);
        $this->assertSame($this->dirA->id, $task->assigned_by);
        $this->assertSame('in_progress', $part->fresh()->status->value);
        // The officer doing the task can see the directive it came from
        $this->actingAs($this->staffA)->get(route('tasks.show', $task))->assertOk()->assertSee('Part of directive');
        $this->actingAs($this->ec)->get(route('directives.show', $part->directive))->assertOk()->assertSee('Passed on');
    }

    public function test_lists_report_and_reminders(): void
    {
        $this->issue($this->dirA, $this->dirA, [$this->staffA, $this->staffA2], ['due_on' => '2026-12-09']);
        $d = Directive::first();
        $this->actingAs($this->staffA)->get(route('directives.index'))->assertOk()->assertSee('Revenue drive');
        $this->actingAs($this->staffB)->get(route('directives.index'))->assertOk()->assertDontSee('Revenue drive');
        $this->actingAs($this->dirA)->get(route('directives.index', ['view' => 'given']))->assertOk()->assertSee('Revenue drive');
        $this->actingAs($this->ec)->get(route('directives.index', ['view' => 'all']))->assertOk()->assertSee('Revenue drive');
        $this->actingAs($this->staffA)->get(route('dashboard'))->assertOk()->assertSee('Directives and tasks');

        // Two days late: a reminder to each officer, once a day
        $this->travelTo('2026-12-11 08:52');
        $this->artisan('directives:reminders')->assertSuccessful();
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'overdue'));
        $this->artisan('directives:reminders')->expectsOutputToContain('Sent 0 reminders');

        // Reported done and left waiting: the issuer is reminded
        app(DirectiveService::class)->report($d->assignments()->where('user_id', $this->staffA->id)->first(), 100, 'Done.', true, [], $this->staffA);
        $this->travelTo('2026-12-16 08:52');
        $this->artisan('directives:reminders')->assertSuccessful();
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'waiting for you'));

        // The report: one finished late, one overdue now
        $this->actingAs($this->dirA)->post(route('directives.parts.review', DirectiveAssignment::where('status', 'submitted')->first()), ['decision' => 'accept']);
        $this->get(route('directives.report', ['from' => '2026-12-01']))->assertOk()->assertSee('Staff A')->assertSee('Staff A2');
        $csv = $this->get(route('directives.report', ['from' => '2026-12-01', 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Staff A2', $csv);
        $this->actingAs($this->staffA)->get(route('directives.report'))->assertForbidden();
    }
}
