<x-app-layout :title="$task->number">
    <x-slot name="header">{{ $task->title }}</x-slot>
    @include('directives.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 text-sm text-gray-600">
                        <p class="font-mono text-xs text-gray-500">{{ $task->number }}</p>
                        @if($task->isPersonal())
                            <p>{{ $task->assignee->name }}'s own task. Only they can see it.</p>
                        @else
                            <p>Given by <strong>{{ $task->assigner->name }}</strong> to <strong>{{ $task->assignee->name }}</strong>{{ $task->assignee->designation ? ', '.$task->assignee->designation : '' }} on {{ $task->created_at->format('j M Y') }}</p>
                        @endif
                    </div>
                    <div class="text-right text-sm">
                        <span class="badge {{ $task->status->badgeClasses() }}">{{ $task->status->label() }}</span>
                        @if($task->urgency->value !== 'normal')<span class="badge {{ $task->urgency->badgeClasses() }}">{{ $task->urgency->label() }}</span>@endif
                        @if($task->due_on)<div @class(['mt-1', 'font-semibold text-red-700' => $task->isOverdue()])>Due {{ $task->due_on->format('l j M Y') }}</div>@endif
                        @if($task->starts_on)<div class="text-xs text-gray-500">Start {{ $task->starts_on->format('j M Y') }}</div>@endif
                    </div>
                </div>
                @if($task->description)<div class="mt-4 whitespace-pre-line text-sm text-gray-800">{{ $task->description }}</div>@endif
                @if($task->directiveAssignment)
                    <p class="mt-3 rounded bg-brand-50 px-3 py-2 text-sm">Part of directive <a href="{{ route('directives.show', $task->directiveAssignment->directive) }}" class="font-medium text-brand-800 hover:underline">{{ $task->directiveAssignment->directive->number }}: {{ $task->directiveAssignment->directive->subject }}</a></p>
                @endif
                @if($task->document)<p class="mt-3 text-sm">On <a href="{{ route('documents.show', $task->document) }}" class="text-brand-700 hover:underline">{{ $task->document->reference ?? 'Draft' }}: {{ $task->document->subject }}</a></p>@endif
                @if($task->attachments->isNotEmpty())
                    <ul class="mt-3 flex flex-wrap gap-2 text-sm">@foreach($task->attachments as $f)<li><a href="{{ route('tasks.paper', [$task, $f]) }}" class="inline-flex items-center gap-1 rounded border border-gray-200 px-2 py-1 text-brand-700 hover:bg-gray-50"><x-icon name="document" class="h-4 w-4" /> {{ $f->original_name }}</a></li>@endforeach</ul>
                @endif
                <div class="mt-4 flex items-center gap-3 text-sm">
                    <div class="h-2 flex-1 overflow-hidden rounded bg-gray-100"><div class="h-full bg-brand-600" style="width: {{ $task->status->value === 'done' ? 100 : $task->progress }}%"></div></div>
                    <span class="text-gray-600">{{ $task->status->value === 'done' ? 100 : $task->progress }}%</span>
                </div>
            </section>

            @if($does && in_array($task->status->value, ['todo', 'in_progress'], true))
                <section class="card border-l-4 border-gold-400 p-5" id="steps">
                    <h2 class="font-semibold">{{ $task->isPersonal() ? 'Move it on' : 'Your work on it' }}</h2>
                    <form method="POST" action="{{ route('tasks.progress', $task) }}" enctype="multipart/form-data" class="mt-3 space-y-3">
                        @csrf
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label for="progress" class="form-label">Progress</label>
                                <select id="progress" name="progress" class="form-input">@foreach(range(0, 90, 10) as $p)<option value="{{ $p }}" @selected($task->progress == $p)>{{ $p }}%</option>@endforeach</select>
                            </div>
                            <div class="sm:col-span-2"><label for="evidence" class="form-label">Evidence (optional)</label><input id="evidence" type="file" name="evidence[]" multiple class="form-input"></div>
                        </div>
                        <div><label for="note" class="form-label">Note{{ $task->isPersonal() ? ' (optional)' : '' }}</label><textarea id="note" name="note" rows="3" maxlength="5000" class="form-input">{{ old('note') }}</textarea>@error('note')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div class="flex flex-wrap gap-2">
                            @if($task->status->value === 'todo')<button name="step" value="start" class="btn-secondary">Start</button>@endif
                            <button name="step" value="progress" class="btn-secondary">Save progress</button>
                            <button name="step" value="done" class="btn-primary">{{ $task->isPersonal() ? 'Mark it done' : 'Report it done' }}</button>
                        </div>
                        @unless($task->isPersonal())<p class="form-help">Say what was done when you report it done; {{ $task->assigner->name }} accepts it or returns it.</p>@endunless
                    </form>
                </section>
            @endif

            @if($manages && ! $task->isPersonal() && $task->status->value === 'review')
                <section class="card border-l-4 border-violet-400 p-5">
                    <h2 class="font-semibold">Reported done</h2>
                    <p class="text-sm text-gray-600">{{ $task->assignee->name }} reported it done{{ $task->submitted_at ? ' on '.$task->submitted_at->format('j M Y') : '' }}. Accept it, or return it with what more is needed.</p>
                    <form method="POST" action="{{ route('tasks.review', $task) }}" class="mt-3 flex flex-wrap items-center gap-2">
                        @csrf
                        <label for="rv" class="sr-only">Note</label>
                        <input id="rv" name="note" maxlength="2000" class="form-input min-w-0 flex-1" placeholder="Note (needed to return it)">
                        <button name="decision" value="accept" class="btn-primary btn-sm">Accept</button>
                        <button name="decision" value="return" class="btn-secondary btn-sm">Return</button>
                    </form>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                </section>
            @endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">History and comments</h2></div>
                <ol class="divide-y divide-gray-100">
                    @foreach($task->comments->sortByDesc('id') as $c)
                        <li class="px-5 py-3 text-sm">
                            <div class="flex flex-wrap justify-between gap-2"><span><strong>{{ $c->label() ?? 'Comment' }}</strong>@if($c->progress !== null) · {{ $c->progress }}%@endif</span><span class="text-xs text-gray-500">{{ $c->user->name }}, {{ $c->created_at->format('j M Y H:i') }}</span></div>
                            @if($c->body)<p class="mt-1 whitespace-pre-line text-gray-700">{{ $c->body }}</p>@endif
                            @if($c->attachments->isNotEmpty())<ul class="mt-1 flex flex-wrap gap-2">@foreach($c->attachments as $f)<li><a href="{{ route('tasks.paper', [$task, $f]) }}" class="text-xs text-brand-700 hover:underline">{{ $f->original_name }}</a></li>@endforeach</ul>@endif
                        </li>
                    @endforeach
                </ol>
                @if($task->status->isOpen() && ($manages || $does))
                    <form method="POST" action="{{ route('tasks.comment', $task) }}" enctype="multipart/form-data" class="space-y-2 border-t border-gray-100 px-5 py-4">
                        @csrf
                        <label for="body" class="form-label">Add a comment</label>
                        <textarea id="body" name="body" rows="2" maxlength="5000" required class="form-input"></textarea>
                        <div class="flex flex-wrap items-center gap-2"><input type="file" name="papers[]" multiple aria-label="Papers" class="form-input w-auto flex-1"><button class="btn-secondary btn-sm">Add</button></div>
                    </form>
                @endif
            </section>
        </div>

        <aside class="space-y-6">
            @if($manages && $task->status->isOpen())
                <section class="card p-5 text-sm">
                    <h2 class="font-semibold">Change</h2>
                    <form method="POST" action="{{ route('tasks.update', $task) }}" class="mt-3 space-y-3">
                        @csrf @method('PUT')
                        <div><label for="e_title" class="form-label">Task</label><input id="e_title" name="title" value="{{ old('title', $task->title) }}" maxlength="200" required class="form-input">@error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><label for="e_desc" class="form-label">Details</label><textarea id="e_desc" name="description" rows="3" maxlength="5000" class="form-input">{{ old('description', $task->description) }}</textarea></div>
                        <div><label for="e_urg" class="form-label">Urgency</label><select id="e_urg" name="urgency" class="form-input">@foreach($urgencies as $v => $l)<option value="{{ $v }}" @selected($task->urgency->value === $v)>{{ $l }}</option>@endforeach</select></div>
                        <div class="grid grid-cols-2 gap-2">
                            <div><label for="e_start" class="form-label">Start</label><input id="e_start" type="date" name="starts_on" value="{{ $task->starts_on?->toDateString() }}" class="form-input"></div>
                            <div><label for="e_due" class="form-label">Due</label><input id="e_due" type="date" name="due_on" value="{{ $task->due_on?->toDateString() }}" class="form-input">@error('due_on')<p class="form-error">{{ $message }}</p>@enderror</div>
                        </div>
                        @if($options)
                            <div><label class="form-label">Officer</label><x-picker name="assigned_to" :options="$options" :selected="$task->assigned_to" /><p class="form-help">Giving it to someone else starts it afresh with them.</p>@error('assigned_to')<p class="form-error">{{ $message }}</p>@enderror</div>
                        @endif
                        <button class="btn-secondary btn-sm">Save</button>
                    </form>
                    <form method="POST" action="{{ route('tasks.cancel', $task) }}" class="mt-4 space-y-2 border-t border-gray-100 pt-3">
                        @csrf
                        <label for="c_note" class="form-label">Cancel the task</label>
                        <input id="c_note" name="note" maxlength="500" class="form-input" placeholder="Reason (optional)">
                        <button class="btn-secondary btn-sm text-red-700">Cancel task</button>
                    </form>
                </section>
            @endif
            @if($task->isPersonal() && $task->status->value === 'done' && $task->assigned_to === auth()->id())
                <section class="card p-5 text-sm">
                    <form method="POST" action="{{ route('tasks.reopen', $task) }}">@csrf<button class="btn-secondary btn-sm">Not done after all: reopen</button></form>
                </section>
            @endif
            <section class="card p-5 text-sm">
                <h2 class="font-semibold">Dates</h2>
                <dl class="mt-2 space-y-1">
                    <div class="flex justify-between"><dt class="text-gray-500">Given</dt><dd>{{ $task->created_at->format('j M Y') }}</dd></div>
                    @if($task->submitted_at && ! $task->isPersonal())<div class="flex justify-between"><dt class="text-gray-500">Reported done</dt><dd>{{ $task->submitted_at->format('j M Y') }}</dd></div>@endif
                    @if($task->completed_at)<div class="flex justify-between"><dt class="text-gray-500">Done</dt><dd>{{ $task->completed_at->format('j M Y') }}</dd></div>@endif
                    @if($task->doneOnTime() !== null)<div class="flex justify-between"><dt class="text-gray-500">On time</dt><dd>{{ $task->doneOnTime() ? 'Yes' : 'No' }}</dd></div>@endif
                </dl>
            </section>
        </aside>
    </div>
</x-app-layout>
