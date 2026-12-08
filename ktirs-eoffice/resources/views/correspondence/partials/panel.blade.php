{{-- The reply followed up on this letter (documents.show). $reply comes from DocumentController::replyPanel. --}}
@php
    $t = $reply['tracker'];
    $owed = $document->type === \App\Enums\DocumentType::Incoming;
@endphp

@foreach($reply['answers'] as $a)
    <div class="rounded-md border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-900">
        {{ $a->isOwed() ? 'Our reply to' : 'Their reply to our letter' }}
        <a href="{{ route('documents.show', $a->document) }}" class="font-medium underline">{{ $a->document->reference }}</a>: {{ \Illuminate\Support\Str::limit($a->document->subject, 80) }}.
    </div>
@endforeach

@if($t)
    <section class="card" id="reply">
        <div class="card-header flex flex-wrap items-center gap-2">
            <h2 class="font-semibold">{{ $t->directionLabel() }}</h2>
            <span class="badge {{ $t->stateClasses() }}">{{ $t->stateLabel() }}</span>
        </div>
        <div class="card-body space-y-3 text-sm">
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                <div><dt class="text-gray-500">{{ $owed ? 'Reply due' : 'Expected by' }}</dt><dd>{{ $t->due_on->format('j M Y') }}</dd></div>
                <div><dt class="text-gray-500">{{ $owed ? 'Prepared by' : 'Followed up by' }}</dt><dd>{{ $t->officer?->name ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Office</dt><dd>{{ \App\Support\Office::label($t->office) }}</dd></div>
                <div><dt class="text-gray-500">{{ $owed ? 'Chased' : 'Reminders sent' }}</dt><dd>{{ $t->chases ? $t->chases.' time'.($t->chases === 1 ? '' : 's').' · last '.$t->last_chased_at?->format('j M') : 'Not yet' }}</dd></div>
                @if($t->answer)
                    <div class="col-span-2"><dt class="text-gray-500">{{ $owed ? 'Our reply' : 'Their reply' }}</dt>
                        <dd><a href="{{ route('documents.show', $t->answer) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $t->answer->reference }}</a>
                            · {{ $t->answer_document_id && $t->answeredOnTime() ? 'on time' : 'after the due date' }}</dd></div>
                @endif
                @if($t->status === \App\Models\ReplyTracker::CLOSED)
                    <div class="col-span-2"><dt class="text-gray-500">Closed by {{ $t->closer?->name }}, {{ $t->closed_at?->format('j M Y') }}</dt>
                        <dd>{{ \App\Models\ReplyTracker::CLOSE_REASONS[$t->close_reason] ?? '' }}. {{ $t->close_note }}</dd></div>
                @endif
            </dl>

            @if($reply['drafts']->isNotEmpty())
                <div>
                    <p class="font-medium">{{ $owed ? 'Letters written in reply' : 'Reminders written' }}</p>
                    <ul class="mt-1 space-y-1">
                        @foreach($reply['drafts'] as $d)
                            <li><a href="{{ route('documents.show', $d) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $d->reference ?? 'Draft' }}</a>
                                <span class="text-gray-600">{{ \Illuminate\Support\Str::limit($d->subject, 60) }}</span>
                                <span class="badge bg-gray-100 text-gray-700">{{ $d->status->label() }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($t->isOpen())
                <div class="flex flex-wrap gap-2">
                    @if($owed)
                        <a href="{{ route('documents.create', ['related' => $document->reference, 'type' => 'outgoing']) }}" class="btn-secondary btn-sm">Write the reply</a>
                    @elseif($reply['manage'])
                        <a href="{{ route('documents.create', ['related' => $document->reference, 'type' => 'outgoing']) }}" class="btn-secondary btn-sm">Write a reminder letter</a>
                    @endif
                </div>
                @if($owed)<p class="text-xs text-gray-500">When the reply is dispatched by Registry, this is closed by itself.</p>
                @else<p class="text-xs text-gray-500">When Registry logs their letter with our reference ({{ $document->reference }}), this is closed by itself.</p>@endif

                @if($reply['note'])
                    <form method="POST" action="{{ route('correspondence.note', $t) }}" class="space-y-1">@csrf
                        <label for="reply-body" class="form-label">Record progress</label>
                        <textarea id="reply-body" name="body" rows="2" required maxlength="2000" class="form-input">{{ old('body') }}</textarea>
                        @error('body')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Save</button>
                    </form>
                @endif

                @if($reply['manage'])
                    <details class="rounded border border-gray-200 p-3" @if($errors->has('note')) open @endif>
                        <summary class="cursor-pointer font-medium text-brand-700">{{ $owed ? 'Chase '.($t->officer?->name ?? 'the officer') : 'Record a reminder sent to them' }}</summary>
                        <form method="POST" action="{{ route('correspondence.chase', $t) }}" class="mt-2 space-y-2">@csrf
                            <textarea name="note" rows="2" required maxlength="1000" aria-label="{{ $owed ? 'Message' : 'How they were reminded' }}" class="form-input"
                                      placeholder="{{ $owed ? 'e.g. The EC asks for the draft by Thursday.' : 'e.g. Phoned their secretary; promised by Friday.' }}"></textarea>
                            @error('note')<p class="form-error">{{ $message }}</p>@enderror
                            <button class="btn-primary btn-sm">{{ $owed ? 'Chase' : 'Record' }}</button>
                        </form>
                    </details>
                    <details class="rounded border border-gray-200 p-3" @if($errors->hasAny(['due_on', 'reason'])) open @endif>
                        <summary class="cursor-pointer font-medium text-brand-700">Change the due date</summary>
                        <form method="POST" action="{{ route('correspondence.due', $t) }}" class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">@csrf
                            <div><label for="reply-due" class="form-label">New date</label><input id="reply-due" type="date" name="due_on" min="{{ today()->toDateString() }}" value="{{ old('due_on', ($t->due_on->isPast() && ! $t->due_on->isToday() ? \App\Support\WorkingDays::add(today(), 2) : $t->due_on)->toDateString()) }}" required class="form-input"></div>
                            <div><label for="reply-reason" class="form-label">Why</label><input id="reply-reason" name="reason" required maxlength="500" value="{{ old('reason') }}" class="form-input"></div>
                            @error('due_on')<p class="form-error sm:col-span-2">{{ $message }}</p>@enderror
                            @error('reason')<p class="form-error sm:col-span-2">{{ $message }}</p>@enderror
                            <div class="sm:col-span-2"><button class="btn-secondary btn-sm">Change</button></div>
                        </form>
                    </details>
                    <details class="rounded border border-gray-200 p-3" @if($errors->has('officer_id')) open @endif>
                        <summary class="cursor-pointer font-medium text-brand-700">Give it to someone else</summary>
                        <form method="POST" action="{{ route('correspondence.reassign', $t) }}" class="mt-2 space-y-2">@csrf
                            <x-picker name="officer_id" :options="$reply['userOptions']" />
                            @error('officer_id')<p class="form-error">{{ $message }}</p>@enderror
                            <input name="note" maxlength="1000" placeholder="Note (optional)" aria-label="Note" class="form-input">
                            <p class="text-xs text-gray-500">If they cannot open the letter, they are copied in.</p>
                            <button class="btn-secondary btn-sm">Give it to them</button>
                        </form>
                    </details>
                    <details class="rounded border border-gray-200 p-3" @if($errors->has('reference')) open @endif>
                        <summary class="cursor-pointer font-medium text-brand-700">{{ $owed ? 'The reply is already in the e-Office' : 'Their reply was logged without our reference' }}</summary>
                        <form method="POST" action="{{ route('correspondence.attach', $t) }}" class="mt-2 space-y-2">@csrf
                            <label for="reply-ref" class="form-label">{{ $owed ? 'Reference of our reply' : 'Reference Registry gave their letter' }}</label>
                            <input id="reply-ref" name="reference" required maxlength="100" value="{{ old('reference') }}" class="form-input font-mono">
                            @error('reference')<p class="form-error">{{ $message }}</p>@enderror
                            <button class="btn-secondary btn-sm">Link it</button>
                        </form>
                    </details>
                    <details class="rounded border border-gray-200 p-3" @if($errors->hasAny(['close_reason', 'close_note'])) open @endif>
                        <summary class="cursor-pointer font-medium text-brand-700">Close without a {{ $owed ? 'reply letter' : 'reply on record' }}</summary>
                        <form method="POST" action="{{ route('correspondence.close', $t) }}" class="mt-2 space-y-2">@csrf
                            <select name="close_reason" required aria-label="Reason" class="form-input">
                                <option value="">Why…</option>
                                @foreach(\App\Models\ReplyTracker::CLOSE_REASONS as $k => $label)<option value="{{ $k }}" @selected(old('close_reason') === $k)>{{ $label }}</option>@endforeach
                            </select>
                            @error('close_reason')<p class="form-error">{{ $message }}</p>@enderror
                            <textarea name="close_note" rows="2" required maxlength="1000" aria-label="Note" placeholder="What happened" class="form-input">{{ old('close_note') }}</textarea>
                            @error('close_note')<p class="form-error">{{ $message }}</p>@enderror
                            <button class="btn-secondary btn-sm">Close</button>
                        </form>
                    </details>
                @endif
            @elseif($reply['manage'])
                <details class="rounded border border-gray-200 p-3" @if($errors->has('reason')) open @endif>
                    <summary class="cursor-pointer font-medium text-brand-700">Reopen</summary>
                    <form method="POST" action="{{ route('correspondence.reopen', $t) }}" class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">@csrf
                        <div><label for="reopen-reason" class="form-label">Why</label><input id="reopen-reason" name="reason" required maxlength="500" class="form-input"></div>
                        <div><label for="reopen-due" class="form-label">Due</label><input id="reopen-due" type="date" name="due_on" min="{{ today()->toDateString() }}" value="{{ \App\Support\WorkingDays::add(today(), 5)->toDateString() }}" class="form-input"></div>
                        @error('reason')<p class="form-error sm:col-span-2">{{ $message }}</p>@enderror
                        <div class="sm:col-span-2"><button class="btn-secondary btn-sm">Reopen</button></div>
                    </form>
                </details>
            @endif

            @if($t->events->isNotEmpty())
                <div>
                    <p class="font-medium">Follow-up</p>
                    <ol class="mt-1 divide-y divide-gray-100">
                        @foreach($t->events->reverse() as $e)
                            <li class="py-1.5"><span class="text-xs text-gray-500">{{ $e->created_at?->format('j M Y, H:i') }} · {{ $e->kindLabel() }} · {{ $e->user?->name }}</span>
                                @if($e->body)<p class="whitespace-pre-line">{{ $e->body }}</p>@endif</li>
                        @endforeach
                    </ol>
                </div>
            @endif
        </div>
    </section>
@elseif($reply['track'])
    <section class="card" id="reply">
        <div class="card-header"><h2 class="font-semibold">{{ $owed ? 'Does it need a reply?' : 'Do we expect a reply?' }}</h2></div>
        <form method="POST" action="{{ route('correspondence.store', $document) }}" class="card-body space-y-3 text-sm">@csrf
            <p class="text-gray-600">{{ $owed ? 'Follow up the reply: whoever prepares it is reminded before the date, and chased after it.' : 'Wait for their reply: you are reminded when the date passes, to send a reminder.' }}</p>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div><label for="track-due" class="form-label">{{ $owed ? 'Reply due' : 'Expected by' }}</label>
                    <input id="track-due" type="date" name="due_on" min="{{ today()->toDateString() }}" value="{{ old('due_on', $reply['defaultDue']) }}" required class="form-input">
                    @error('due_on')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label class="form-label">{{ $owed ? 'Prepared by' : 'Followed up by' }}</label>
                    <x-picker name="officer_id" :options="$reply['userOptions']" :selected="old('officer_id', $reply['defaultOfficer'])" />
                    @error('officer_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            </div>
            <div><label for="track-note" class="form-label">Note (optional)</label>
                <input id="track-note" name="note" maxlength="1000" value="{{ old('note') }}" class="form-input" placeholder="{{ $owed ? 'e.g. The EC wants to sign it.' : 'e.g. They promised to reply after their board meets.' }}"></div>
            <button class="btn-primary btn-sm">{{ $owed ? 'Follow up the reply' : 'Wait for their reply' }}</button>
        </form>
    </section>
@endif
