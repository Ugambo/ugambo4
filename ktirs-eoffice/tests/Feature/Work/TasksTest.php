<?php

namespace Tests\Feature\Work;

use App\Models\Task;
use App\Notifications\OfficeNotice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Tasks: anyone keeps their own; heads give them to officers under them, who start, record progress and report
 * them done for the giver to accept or return. The board shows them by status.
 */
class TasksTest extends DocumentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00');
        Notification::fake();
        Storage::fake('local');
    }

    private function give($from, $to, array $extra = [])
    {
        return $this->actingAs($from)->post(route('tasks.store'), $extra + ['assigned_to' => $to->id, 'title' => 'Check the returns', 'urgency' => 'normal', 'due_on' => '2026-12-10']);
    }

    public function test_personal_tasks_are_private_and_done_at_once(): void
    {
        $this->give($this->staffA, $this->staffA)->assertRedirect();
        $t = Task::first();
        $this->assertTrue($t->isPersonal());
        $this->actingAs($this->dirA)->get(route('tasks.show', $t))->assertForbidden(); // even the Director
        $this->actingAs($this->staffA)->post(route('tasks.progress', $t), ['step' => 'done'])->assertRedirect();
        $this->assertSame('done', $t->fresh()->status->value);
        $this->post(route('tasks.reopen', $t))->assertRedirect();
        $this->assertSame('in_progress', $t->fresh()->status->value);
        // Staff cannot give tasks to others
        $this->give($this->staffA, $this->staffA2)->assertSessionHasErrors('assigned_to');
    }

    public function test_given_task_flow_with_review(): void
    {
        $this->give($this->dirA, $this->staffA, ['papers' => [UploadedFile::fake()->create('list.pdf', 10, 'application/pdf')]])->assertRedirect();
        $t = Task::first();
        $this->assertStringStartsWith('KTIRS/DIRA/TSK/2026/', $t->number);
        Notification::assertSentTo($this->staffA, OfficeNotice::class);
        $this->give($this->dirA, $this->staffB)->assertSessionHasErrors('assigned_to');
        $this->actingAs($this->staffB)->get(route('tasks.show', $t))->assertForbidden();

        $this->actingAs($this->staffA)->get(route('tasks.show', $t))->assertOk()->assertSee('Report it done')->assertSee('list.pdf');
        $this->post(route('tasks.progress', $t), ['step' => 'start'])->assertRedirect();
        $this->post(route('tasks.progress', $t), ['step' => 'progress', 'progress' => 50, 'note' => 'Half.'])->assertRedirect();
        $this->assertSame(50, $t->fresh()->progress);
        $this->post(route('tasks.progress', $t), ['step' => 'done'])->assertSessionHasErrors('note');
        $this->post(route('tasks.progress', $t), ['step' => 'done', 'note' => 'All checked.', 'evidence' => [UploadedFile::fake()->create('report.pdf', 10, 'application/pdf')]])->assertRedirect();
        $this->assertSame('review', $t->fresh()->status->value);
        // The officer cannot accept their own work
        $this->post(route('tasks.review', $t), ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('tasks.review', $t), ['decision' => 'return', 'note' => 'Two missing.'])->assertRedirect();
        $this->assertSame('in_progress', $t->fresh()->status->value);
        $this->actingAs($this->staffA)->post(route('tasks.progress', $t), ['step' => 'done', 'note' => 'Added the two.']);
        $this->actingAs($this->dirA)->post(route('tasks.review', $t), ['decision' => 'accept'])->assertRedirect();
        $this->assertSame('done', $t->fresh()->status->value);
        $this->assertTrue($t->fresh()->doneOnTime());
        // Papers on comments download
        $paper = $t->comments()->where('kind', 'submitted')->first()->attachments()->first();
        $this->get(route('tasks.paper', [$t, $paper]))->assertOk();
        $this->actingAs($this->staffB)->get(route('tasks.paper', [$t, $paper]))->assertForbidden();
    }

    public function test_change_reassign_comment_and_cancel(): void
    {
        $this->give($this->dirA, $this->staffA);
        $t = Task::first();
        $this->actingAs($this->staffA)->post(route('tasks.comment', $t), ['body' => 'Which year?'])->assertRedirect();
        Notification::assertSentTo($this->dirA, OfficeNotice::class);
        $this->put(route('tasks.update', $t), ['title' => 'Mine now', 'urgency' => 'normal'])->assertForbidden();
        $this->actingAs($this->dirA)->put(route('tasks.update', $t), ['title' => 'Check the 2025 returns', 'urgency' => 'urgent', 'due_on' => '2026-12-11', 'assigned_to' => $this->staffB->id])->assertSessionHasErrors('assigned_to');
        $this->put(route('tasks.update', $t), ['title' => 'Check the 2025 returns', 'urgency' => 'urgent', 'due_on' => '2026-12-11', 'assigned_to' => $this->staffA2->id])->assertRedirect();
        $t->refresh();
        $this->assertSame($this->staffA2->id, $t->assigned_to);
        $this->assertSame('Check the 2025 returns', $t->title);
        $this->actingAs($this->staffA)->get(route('tasks.show', $t))->assertForbidden();
        $this->actingAs($this->dirA)->post(route('tasks.cancel', $t), ['note' => 'No longer needed.'])->assertRedirect(route('tasks.index'));
        $this->assertSame('cancelled', $t->fresh()->status->value);
    }

    public function test_board_list_and_team_views(): void
    {
        $this->give($this->dirA, $this->staffA, ['title' => 'Board task']);
        $this->give($this->hodA, $this->staffA, ['title' => 'Unit task']);
        $this->give($this->staffA, $this->staffA, ['title' => 'Own task']);
        $this->actingAs($this->staffA)->get(route('tasks.index'))->assertOk()->assertSee('Board task')->assertSee('Own task')->assertSee('To do');
        $this->get(route('tasks.index', ['layout' => 'list']))->assertOk()->assertSee('Unit task');
        // The Director's team view shows tasks given to their people, not personal ones
        $this->actingAs($this->dirA)->get(route('tasks.index', ['view' => 'team']))->assertOk()->assertSee('Unit task')->assertDontSee('Own task');
        $this->actingAs($this->dirA)->get(route('tasks.index', ['view' => 'given']))->assertOk()->assertSee('Board task')->assertDontSee('Unit task');
        $this->actingAs($this->staffB)->get(route('tasks.index', ['view' => 'team']))->assertOk()->assertDontSee('Board task');
        $this->actingAs($this->dirA)->get(route('tasks.create'))->assertOk()->assertSee('(myself)')->assertSee('Staff A');
    }
}
