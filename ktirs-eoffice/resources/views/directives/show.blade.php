<x-app-layout :title="$directive->number">
    <x-slot name="header">{{ $directive->subject }}</x-slot>
    @include('directives.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="font-mono text-xs text-gray-500">{{ $directive->number }}</p>
                        <p class="text-sm text-gray-600">From <strong>{{ $directive->issuer->name }}</strong>{{ $directive->issuer->designation ? ', '.$directive->issuer->designation : '' }}
                            · {{ $directive->created_at->format('j M Y') }}@if($directive->recorded_by !== $directive->issued_by) · entered by {{ $directive->recorder->name }}@endif</p>
                    </div>
                    <div class="text-right text-sm">
                        <span class="badge {{ $directive->status->badgeClasses() }}">{{ $directive->status->label() }}</span>
                        @if($directive->urgency->value !== 'normal')<span class="badge {{ $directive->urgency->badgeClasses() }}">{{ $directive->urgency->label() }}</span>@endif
                        <div @class(['mt-1', 'font-semibold text-red-700' => $directive->isOverdue()])>Due {{ $directive->due_on->format('l j M Y') }}</div>
                    </div>
                </div>
                <div class="prose prose-sm mt-4 max-w-none whitespace-pre-line text-gray-800">{{ $directive->instruction }}</div>
                @if($directive->document)<p class="mt-3 text-sm">On <a href="{{ route('documents.show', $directive->document) }}" class="text-brand-700 hover:underline">{{ $directive->document->reference ?? "Draft" }}: {{ $directive->document->subject }}</a></p>@endif
                @if($directive->attachments->isNotEmpty())
                    <ul class="mt-3 flex flex-wrap gap-2 text-sm">@foreach($directive->attachments as $f)<li><a href="{{ route('directives.paper', [$directive, $f]) }}" class="inline-flex items-center gap-1 rounded border border-gray-200 px-2 py-1 text-brand-700 hover:bg-gray-50"><x-icon name="document" class="h-4 w-4" /> {{ $f->original_name }}</a></li>@endforeach</ul>
                @endif
                @if(! $directive->status->isOpen() && $directive->closing_note)<p class="mt-3 rounded bg-gray-50 px-3 py-2 text-sm">{{ $directive->status->label() }} by {{ $directive->closer?->name }} on {{ $directive->closed_at?->format('j M Y') }}: {{ $directive->closing_note }}</p>@endif
            </section>

            @if($mine && $mine->status->isWorking())
                <section class="card border-l-4 border-gold-400 p-5" id="my-part">
                    <h2 class="font-semibold">Your part</h2>
                    <p class="text-sm text-gray-600">Record progress as you go, then report it done with what was done and any evidence. {{ $directive->issuer->name }} accepts it or returns it.</p>
                    <form method="POST" action="{{ route('directives.parts.report', $mine) }}" enctype="multipart/form-data" class="mt-3 space-y-3">
                        @csrf
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label for="progress" class="form-label">Progress</label>
                                <select id="progress" name="progress" class="form-input">@foreach(range(0, 90, 10) as $p)<option value="{{ $p }}" @selected($mine->progress == $p)>{{ $p }}%</option>@endforeach</select>
                            </div>
                            <div class="sm:col-span-2"><label for="evidence" class="form-label">Evidence (optional)</label><input id="evidence" type="file" name="evidence[]" multiple class="form-input"></div>
                        </div>
                        <div><label for="note" class="form-label">What has been done</label><textarea id="note" name="note" rows="3" maxlength="5000" class="form-input">{{ old('note') }}</textarea>@error('note')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div class="flex flex-wrap gap-2">
                            <button class="btn-secondary">Save progress</button>
                            <button name="done" value="1" class="btn-primary">Report it done</button>
                        </div>
                    </form>
                    @if($teamOptions)
                        <details class="mt-4 rounded border border-gray-200 p-3 text-sm">
                            <summary class="cursor-pointer font-medium text-brand-800">Pass it on to someone under you as a task</summary>
                            <form method="POST" action="{{ route('directives.parts.task', $mine) }}" class="mt-3 space-y-3">
                                @csrf
                                <div><label class="form-label">Officer</label><x-picker name="assigned_to" :options="$teamOptions" />@error('assigned_to')<p class="form-error">{{ $message }}</p>@enderror</div>
                                <div><label for="t_title" class="form-label">Task</label><input id="t_title" name="title" value="{{ old('title', $directive->subject) }}" maxlength="200" required class="form-input"></div>
                                <div><label for="t_desc" class="form-label">Details</label><textarea id="t_desc" name="description" rows="2" maxlength="5000" class="form-input"></textarea></div>
                                <div><label for="t_due" class="form-label">Due</label><input id="t_due" type="date" name="due_on" value="{{ $directive->due_on->copy()->subDay()->max(today())->toDateString() }}" min="{{ today()->toDateString() }}" class="form-input w-auto"></div>
                                <button class="btn-secondary btn-sm">Give the task</button>
                                <p class="form-help">You stay answerable for your part; report it done when the task is finished.</p>
                            </form>
                        </details>
                    @endif
                </section>
            @endif

            <section class="card">
                <div class="card-header flex items-center justify-between"><h2 class="font-semibold">Officers</h2><span class="text-sm text-gray-500">{{ $directive->completion() }}% done</span></div>
                <ul class="divide-y divide-gray-100">
                    @foreach($directive->assignments as $a)
                        <li class="px-5 py-3 text-sm">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div><strong>{{ $a->user->name }}</strong> <span class="text-xs text-gray-500">{{ $a->user->designation }} · {{ $a->user->directorate?->abbreviation ?? 'Office of the EC' }}</span></div>
                                <span class="badge {{ $a->status->badgeClasses() }}">{{ $a->status->label() }}</span>
                            </div>
                            <div class="mt-2 h-1.5 w-full overflow-hidden rounded bg-gray-100"><div class="h-full bg-brand-600" style="width: {{ $a->status->isFinished() ? 100 : $a->progress }}%"></div></div>
                            @if($a->response)<p class="mt-2 text-gray-700">{{ $a->response }}</p>@endif
                            @if($a->tasks->isNotEmpty())<p class="mt-1 text-xs text-gray-500">Passed on: @foreach($a->tasks as $t)<a href="{{ route('tasks.show', $t) }}" class="text-brand-700 hover:underline">{{ $t->assignee->name }} ({{ mb_strtolower($t->status->label()) }})</a>@if(! $loop->last), @endif @endforeach</p>@endif
                            @if($manages && $a->status->value === 'submitted' && $directive->status->isOpen())
                                <form method="POST" action="{{ route('directives.parts.review', $a) }}" class="mt-2 flex flex-wrap items-center gap-2">
                                    @csrf
                                    <label for="rv{{ $a->id }}" class="sr-only">Note</label>
                                    <input id="rv{{ $a->id }}" name="note" maxlength="2000" class="form-input min-w-0 flex-1" placeholder="Note (needed to return it)">
                                    <button name="decision" value="accept" class="btn-primary btn-sm">Accept</button>
                                    <button name="decision" value="return" class="btn-secondary btn-sm">Return</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">History</h2></div>
                <ol class="divide-y divide-gray-100">
                    @foreach($directive->updates->reverse() as $u)
                        <li class="px-5 py-3 text-sm">
                            <div class="flex flex-wrap justify-between gap-2"><span><strong>{{ $u->label() }}</strong>@if($u->assignment && ! in_array($u->kind, ['added'], true) && $u->assignment->user_id !== $u->user_id) · {{ $u->assignment->user->name }}@endif @if($u->progress !== null && $u->kind === 'progress') · {{ $u->progress }}%@endif</span>
                                <span class="text-xs text-gray-500">{{ $u->user->name }}, {{ $u->created_at->format('j M Y H:i') }}</span></div>
                            @if($u->body)<p class="mt-1 whitespace-pre-line text-gray-700">{{ $u->body }}</p>@endif
                            @if($u->attachments->isNotEmpty())<ul class="mt-1 flex flex-wrap gap-2">@foreach($u->attachments as $f)<li><a href="{{ route('directives.paper', [$directive, $f]) }}" class="text-xs text-brand-700 hover:underline">{{ $f->original_name }}</a></li>@endforeach</ul>@endif
                        </li>
                    @endforeach
                </ol>
                @if($directive->status->isOpen() && ($manages || $mine))
                    <form method="POST" action="{{ route('directives.note', $directive) }}" enctype="multipart/form-data" class="space-y-2 border-t border-gray-100 px-5 py-4">
                        @csrf
                        <label for="body" class="form-label">Add a note</label>
                        <textarea id="body" name="body" rows="2" maxlength="5000" required class="form-input"></textarea>
                        <div class="flex flex-wrap items-center gap-2"><input type="file" name="papers[]" multiple aria-label="Papers" class="form-input w-auto flex-1"><button class="btn-secondary btn-sm">Add</button></div>
                    </form>
                @endif
            </section>
        </div>

        <aside class="space-y-6">
            @if($manages && $directive->status->isOpen())
                <section class="card space-y-4 p-5 text-sm">
                    <h2 class="font-semibold">Manage</h2>
                    @if($addOptions)
                        <form method="POST" action="{{ route('directives.officers', $directive) }}" class="space-y-2">
                            @csrf
                            <label class="form-label">Add officers</label>
                            <x-picker name="to" :options="$addOptions" multiple />
                            <button class="btn-secondary btn-sm">Add</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('directives.due', $directive) }}" class="flex items-end gap-2">
                        @csrf
                        <div class="flex-1"><label for="due" class="form-label">Due date</label><input id="due" type="date" name="due_on" value="{{ $directive->due_on->toDateString() }}" min="{{ today()->toDateString() }}" class="form-input"></div>
                        <button class="btn-secondary btn-sm">Change</button>
                    </form>
                    <form method="POST" action="{{ route('directives.close', $directive) }}" class="space-y-2 border-t border-gray-100 pt-3">
                        @csrf
                        <label for="closing_note" class="form-label">Close or withdraw</label>
                        <input id="closing_note" name="closing_note" maxlength="500" required class="form-input" placeholder="Reason">
                        <div class="flex gap-2"><button name="action" value="close" class="btn-secondary btn-sm">Close</button><button name="action" value="withdraw" class="btn-secondary btn-sm text-red-700">Withdraw</button></div>
                        <p class="form-help">Closing ends it with what has been done; parts not accepted are closed. It is completed by itself when every part is accepted.</p>
                    </form>
                </section>
            @endif
            <section class="card p-5 text-sm">
                <h2 class="font-semibold">At a glance</h2>
                <dl class="mt-2 space-y-1">
                    <div class="flex justify-between"><dt class="text-gray-500">Officers</dt><dd>{{ $directive->assignments->count() }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Accepted</dt><dd>{{ $directive->assignments->filter(fn ($a) => $a->status->value === 'completed')->count() }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">To review</dt><dd>{{ $directive->assignments->filter(fn ($a) => $a->status->value === 'submitted')->count() }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Still working</dt><dd>{{ $directive->assignments->filter(fn ($a) => $a->status->isWorking())->count() }}</dd></div>
                </dl>
            </section>
        </aside>
    </div>
</x-app-layout>
