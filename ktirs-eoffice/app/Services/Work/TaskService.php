<?php

namespace App\Services\Work;

use App\Enums\TaskStatus;
use App\Enums\Urgency;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\DirectiveAccess;
use App\Support\ReferenceNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tasks: given by a head to someone under them (or kept for oneself), started, updated with progress and
 * comments, reported done with evidence, and accepted or returned by whoever gave it. A task kept for oneself
 * needs no review.
 */
class TaskService
{
    /**
     * @param  array{title: string, description?: string|null, urgency: string, starts_on?: string|null, due_on?: string|null, directive_assignment_id?: int|null, document_id?: int|null}  $data
     */
    public function create(User $assigner, User $assignee, array $data, array $papers, User $by): Task
    {
        if (! $by->is($assigner) && ! $by->canActFor($assigner)) {
            throw new AuthorizationException('You do not act for this officer.');
        }
        if (! DirectiveAccess::canAssign($assigner, $assignee)) {
            throw ValidationException::withMessages(['assigned_to' => $assignee->name.' is not under '.$assigner->name.'.']);
        }
        if (! empty($data['due_on']) && Carbon::parse($data['due_on'])->lt(today())) {
            throw ValidationException::withMessages(['due_on' => 'The due date cannot be in the past.']);
        }
        if (! empty($data['due_on']) && ! empty($data['starts_on']) && $data['due_on'] < $data['starts_on']) {
            throw ValidationException::withMessages(['due_on' => 'The due date must be on or after the start.']);
        }

        $task = DB::transaction(function () use ($assigner, $assignee, $data, $papers, $by) {
            $task = Task::create([
                'number' => ReferenceNumber::task($assignee), 'title' => trim($data['title']), 'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
                'assigned_to' => $assignee->id, 'assigned_by' => $assigner->id, 'directorate_id' => $assignee->directorate_id, 'department_id' => $assignee->department_id,
                'urgency' => $data['urgency'] ?? Urgency::Normal->value, 'starts_on' => $data['starts_on'] ?? null, 'due_on' => $data['due_on'] ?? null,
                'status' => TaskStatus::Todo, 'progress' => 0, 'directive_assignment_id' => $data['directive_assignment_id'] ?? null, 'document_id' => $data['document_id'] ?? null,
            ]);
            Attachments::storeMany($papers, $task, $by);
            $this->log($task, $by, 'created', $by->is($assigner) ? null : 'Recorded by '.$by->name.' for '.$assigner->name);

            return $task;
        });
        if (! $task->isPersonal() && $assignee->is_active) {
            Notification::send($assignee, new OfficeNotice('New task from '.$assigner->name, $task->title.($task->due_on ? '. Due '.$task->due_on->format('j M').'.' : '.'),
                'tasks.show', ['task' => $task->id], $task->number));
        }

        return $task;
    }

    /** The officer moves the task on: start, record progress, or report it done (done at once if it is their own). */
    public function progress(Task $task, string $step, int $progress, ?string $note, array $evidence, User $by): void
    {
        if (! DirectiveAccess::doesTask($by, $task)) {
            throw new AuthorizationException('This task is not yours.');
        }
        if (! in_array($task->status, [TaskStatus::Todo, TaskStatus::InProgress], true)) {
            throw ValidationException::withMessages(['step' => 'This task is '.mb_strtolower($task->status->label()).'.']);
        }
        $done = $step === 'done';
        if ($done && ! $task->isPersonal() && ! trim((string) $note)) {
            throw ValidationException::withMessages(['note' => 'Say what was done.']);
        }
        DB::transaction(function () use ($task, $step, $progress, $note, $evidence, $done, $by) {
            if ($done) {
                $task->forceFill($task->isPersonal()
                    ? ['status' => TaskStatus::Done, 'progress' => 100, 'completed_at' => now(), 'submitted_at' => now()]
                    : ['status' => TaskStatus::Review, 'progress' => 100, 'submitted_at' => now()])->save();
                $kind = $task->isPersonal() ? 'done' : 'submitted';
            } else {
                $task->forceFill(['status' => TaskStatus::InProgress, 'progress' => $step === 'start' ? max($task->progress, 0) : max(0, min(99, $progress))])->save();
                $kind = $step === 'start' ? 'started' : 'progress';
            }
            $c = $this->log($task, $by, $kind, $note ? trim($note) : null, $kind === 'progress' ? $task->progress : null);
            Attachments::storeMany($evidence, $c, $by);
        });
        if ($done && ! $task->isPersonal() && $task->assigner?->is_active) {
            Notification::send($task->assigner, new OfficeNotice('Task reported done', $task->assignee->name.': '.$task->title.'.', 'tasks.show', ['task' => $task->id], $task->number));
        }
    }

    public function review(Task $task, bool $accept, ?string $note, User $by): void
    {
        if (! DirectiveAccess::managesTask($by, $task) || $task->isPersonal()) {
            throw new AuthorizationException('Only whoever gave the task can review it.');
        }
        if ($task->status !== TaskStatus::Review) {
            throw ValidationException::withMessages(['note' => 'Nothing to review: the task has not been reported done.']);
        }
        if (! $accept && ! trim((string) $note)) {
            throw ValidationException::withMessages(['note' => 'Say what more is needed.']);
        }
        DB::transaction(function () use ($task, $accept, $note, $by) {
            $task->forceFill($accept ? ['status' => TaskStatus::Done, 'completed_at' => now()] : ['status' => TaskStatus::InProgress, 'progress' => 90, 'submitted_at' => null])->save();
            $this->log($task, $by, $accept ? 'accepted' : 'returned', $note ? trim($note) : null);
        });
        if ($task->assignee?->is_active) {
            Notification::send($task->assignee, new OfficeNotice($accept ? 'Task accepted as done' : 'Task returned for more work',
                $task->title.($note ? ': '.$note : '.'), 'tasks.show', ['task' => $task->id], $task->number));
        }
    }

    public function comment(Task $task, string $body, array $papers, User $by): void
    {
        if (! DirectiveAccess::managesTask($by, $task) && ! DirectiveAccess::doesTask($by, $task)) {
            throw new AuthorizationException('Only the officer and whoever gave the task can write on it.');
        }
        $c = $this->log($task, $by, 'comment', trim($body));
        Attachments::storeMany($papers, $c, $by);
        $other = DirectiveAccess::doesTask($by, $task) ? $task->assigner : $task->assignee;
        if (! $task->isPersonal() && $other && ! $other->is($by) && $other->is_active) {
            Notification::send($other, new OfficeNotice('Comment on a task', $by->name.': '.Str::limit($body, 120), 'tasks.show', ['task' => $task->id], $task->number));
        }
    }

    /** Whoever gave it changes the title, dates, urgency or the officer doing it. */
    public function change(Task $task, array $data, ?User $to, User $by): void
    {
        if (! DirectiveAccess::managesTask($by, $task)) {
            throw new AuthorizationException('Only whoever gave the task can change it.');
        }
        if (! $task->status->isOpen()) {
            throw ValidationException::withMessages(['title' => 'This task is '.mb_strtolower($task->status->label()).'.']);
        }
        $reassign = $to && $to->id !== $task->assigned_to;
        if ($reassign && ($task->isPersonal() || ! DirectiveAccess::canAssign($task->assigner, $to) || $to->is($task->assigner))) {
            throw ValidationException::withMessages(['assigned_to' => $to->name.' is not under '.$task->assigner->name.'.']);
        }
        $before = $task->assignee;
        DB::transaction(function () use ($task, $data, $to, $reassign, $by) {
            $task->fill(array_intersect_key($data, array_flip(['title', 'description', 'urgency', 'starts_on', 'due_on'])));
            $changes = array_keys($task->getDirty());
            if ($reassign) {
                $task->fill(['assigned_to' => $to->id, 'directorate_id' => $to->directorate_id, 'department_id' => $to->department_id, 'status' => TaskStatus::Todo, 'progress' => 0, 'submitted_at' => null]);
            }
            $task->save();
            if ($reassign) {
                $this->log($task, $by, 'reassigned', 'To '.$to->name);
            } elseif ($changes) {
                $this->log($task, $by, 'changed', implode(', ', array_map(fn ($k) => str_replace('_on', ' date', $k), $changes)));
            }
        });
        if ($reassign) {
            if ($to->is_active) {
                Notification::send($to, new OfficeNotice('New task from '.$task->assigner->name, $task->title.'.', 'tasks.show', ['task' => $task->id], $task->number));
            }
            if ($before?->is_active) {
                Notification::send($before, new OfficeNotice('Task given to someone else', $task->title.' now with '.$to->name.'.', 'tasks.index', [], $task->number));
            }
        }
    }

    public function cancel(Task $task, ?string $note, User $by): void
    {
        if (! DirectiveAccess::managesTask($by, $task)) {
            throw new AuthorizationException('Only whoever gave the task can cancel it.');
        }
        if (! $task->status->isOpen()) {
            throw ValidationException::withMessages(['note' => 'This task is '.mb_strtolower($task->status->label()).'.']);
        }
        $task->forceFill(['status' => TaskStatus::Cancelled])->save();
        $this->log($task, $by, 'cancelled', $note ? trim($note) : null);
        if (! $task->isPersonal() && $task->assignee?->is_active) {
            Notification::send($task->assignee, new OfficeNotice('Task cancelled', $task->title.($note ? ': '.$note : '.'), 'tasks.show', ['task' => $task->id], $task->number));
        }
    }

    /** A personal task done by mistake goes back on the list. */
    public function reopen(Task $task, User $by): void
    {
        if (! $task->isPersonal() || $task->assigned_to !== $by->id || $task->status !== TaskStatus::Done) {
            throw new AuthorizationException('Only your own finished to-do can be reopened.');
        }
        $task->forceFill(['status' => TaskStatus::InProgress, 'completed_at' => null, 'progress' => 90])->save();
        $this->log($task, $by, 'reopened');
    }

    private function log(Task $task, User $by, string $kind, ?string $body = null, ?int $progress = null): TaskComment
    {
        return $task->comments()->create(['user_id' => $by->id, 'kind' => $kind, 'body' => $body, 'progress' => $progress]);
    }
}
