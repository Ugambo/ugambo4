<?php

namespace App\Http\Controllers\Work;

use App\Enums\TaskStatus;
use App\Enums\Urgency;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Services\Work\DirectiveService;
use App\Services\Work\TaskService;
use App\Support\Attachments;
use App\Support\DirectiveAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Tasks: my tasks, tasks I gave, my people's tasks, as a list or a board; each task's page and its steps. */
class TaskController extends Controller
{
    public function __construct(private TaskService $tasks) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'view' => ['nullable', 'in:mine,given,team'], 'layout' => ['nullable', 'in:board,list'],
            'status' => ['nullable', 'in:open,overdue,review,done,cancelled,all'], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        $view = $filters['view'] ?? 'mine';
        $layout = $filters['layout'] ?? 'board';
        $status = $filters['status'] ?? 'open';
        $heads = DirectiveAccess::issues($user);
        if ($view === 'team' && ! $heads) {
            $view = 'mine';
        }

        $base = Task::query()->with('assignee.directorate', 'assigner')
            ->when($view === 'mine', fn ($q) => $q->where('assigned_to', $user->id))
            ->when($view === 'given', fn ($q) => $q->where('assigned_by', $user->id)->where('assigned_to', '!=', $user->id))
            ->when($view === 'team', fn ($q) => DirectiveAccess::scopeTeam($q, $user))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('title', 'like', "%{$t}%")->orWhere('number', 'like', "%{$t}%")));

        if ($layout === 'board') {
            $columns = collect(TaskStatus::board())->mapWithKeys(fn (TaskStatus $s) => [$s->value => (clone $base)->where('status', $s->value)
                ->when($s === TaskStatus::Done, fn ($q) => $q->where('completed_at', '>=', now()->subDays(14)))
                ->orderByRaw('case when due_on is null then 1 else 0 end')->orderBy('due_on')->orderByDesc('id')->limit(60)->get()]);
            $list = null;
        } else {
            $columns = null;
            $list = (clone $base)
                ->when($status === 'open', fn ($q) => $q->open())
                ->when($status === 'overdue', fn ($q) => $q->whereIn('status', ['todo', 'in_progress'])->whereDate('due_on', '<', today()))
                ->when(in_array($status, ['review', 'done', 'cancelled'], true), fn ($q) => $q->where('status', $status))
                ->orderByRaw("case when status in ('todo','in_progress','review') then 0 else 1 end")->orderByRaw('case when due_on is null then 1 else 0 end')->orderBy('due_on')->orderByDesc('id')
                ->paginate(30)->withQueryString();
        }

        return view('tasks.index', [
            'view' => $view, 'layout' => $layout, 'status' => $status, 'filters' => $filters, 'columns' => $columns, 'list' => $list, 'heads' => $heads,
            'counts' => [
                'mine' => Task::where('assigned_to', $user->id)->whereIn('status', ['todo', 'in_progress'])->count(),
                'review' => Task::where('assigned_by', $user->id)->where('assigned_to', '!=', $user->id)->where('status', 'review')->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();

        return view('tasks.create', [
            'options' => $this->options($user), 'urgencies' => Urgency::options(),
            'due' => collect(Urgency::cases())->mapWithKeys(fn ($u) => [$u->value => DirectiveService::suggestedDue($u)->toDateString()]),
            'selected' => $request->integer('to') ?: $user->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'urgency' => ['required', Rule::enum(Urgency::class)],
            'starts_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date'],
        ] + Attachments::rules('papers'), Attachments::messages('papers'), ['assigned_to' => 'officer', 'due_on' => 'due date']);
        $task = $this->tasks->create($request->user(), User::findOrFail($data['assigned_to']), $data, $request->file('papers', []), $request->user());

        return redirect()->route('tasks.show', $task)->with('status', $task->isPersonal() ? 'Added to your tasks.' : 'Task '.$task->number.' given to '.$task->assignee->name.'.');
    }

    public function show(Request $request, Task $task): View
    {
        $user = $request->user();
        $task->load('assignee.directorate', 'assigner', 'document', 'attachments', 'directiveAssignment.directive', 'comments.user', 'comments.attachments');
        abort_unless(DirectiveAccess::canSeeTask($user, $task), 403);
        $manages = DirectiveAccess::managesTask($user, $task);

        return view('tasks.show', [
            'task' => $task, 'manages' => $manages, 'does' => DirectiveAccess::doesTask($user, $task),
            'options' => $manages && ! $task->isPersonal() ? collect($this->options($task->assigner))->reject(fn ($o) => $o['id'] === $task->assigned_by)->values()->all() : [],
            'urgencies' => Urgency::options(),
        ]);
    }

    public function progress(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate(['step' => ['required', 'in:start,progress,done'], 'progress' => ['nullable', 'integer', 'min:0', 'max:100'], 'note' => ['nullable', 'string', 'max:5000']]
            + Attachments::rules('evidence'), Attachments::messages('evidence'));
        $this->tasks->progress($task, $data['step'], (int) ($data['progress'] ?? $task->progress), $data['note'] ?? null, $request->file('evidence', []), $request->user());

        return back()->with('status', match ($data['step']) {
            'start' => 'Started.',
            'done' => $task->isPersonal() ? 'Done.' : 'Reported done. '.$task->assigner->name.' has been told.',
            default => 'Progress recorded.',
        });
    }

    public function review(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:accept,return'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->tasks->review($task, $data['decision'] === 'accept', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'accept' ? 'Accepted as done.' : 'Returned to '.$task->assignee->name.'.');
    }

    public function comment(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules('papers'), Attachments::messages('papers'));
        $this->tasks->comment($task, $data['body'], $request->file('papers', []), $request->user());

        return back()->with('status', 'Comment added.');
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'urgency' => ['required', Rule::enum(Urgency::class)],
            'starts_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $this->tasks->change($task, $data, isset($data['assigned_to']) ? User::find($data['assigned_to']) : null, $request->user());

        return back()->with('status', 'Saved.');
    }

    public function cancel(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->tasks->cancel($task, $data['note'] ?? null, $request->user());

        return redirect()->route('tasks.index')->with('status', 'Task cancelled.');
    }

    public function reopen(Request $request, Task $task): RedirectResponse
    {
        $this->tasks->reopen($task, $request->user());

        return back()->with('status', 'Back on your list.');
    }

    public function paper(Request $request, Task $task, Attachment $attachment): Response
    {
        abort_unless(DirectiveAccess::canSeeTask($request->user(), $task), 403);
        $belongs = ($attachment->attachable_type === $task->getMorphClass() && (int) $attachment->attachable_id === $task->id)
            || ($attachment->attachable_type === (new TaskComment)->getMorphClass() && $task->comments()->whereKey($attachment->attachable_id)->exists());
        abort_unless($belongs && Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Myself first, then the people under me. @return list<array{id: int, name: string, detail: string}> */
    private function options(User $user): array
    {
        $me = [['id' => $user->id, 'name' => $user->name.' (myself)', 'detail' => 'A task for my own list']];

        return array_merge($me, DirectiveAccess::recipients($user)->with('directorate')->get()
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'detail' => trim(($u->designation ?: $u->rank->label()).' · '.($u->directorate?->abbreviation ?? 'Office of the EC'))])->all());
    }
}
