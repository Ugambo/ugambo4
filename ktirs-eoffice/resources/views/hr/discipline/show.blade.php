<x-app-layout :title="$case->number">
    <x-slot name="header">{{ $case->subject }}</x-slot>
    @include('hr.discipline.nav')
    @php
        $s = $case->status->value;
        $penaltyOptions = collect(\App\Enums\DisciplinePenalty::cases());
        $userOptions = $people->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'detail' => (string) $u->designation])->values();
        $when = $case->hearing_on ? $case->hearing_on->format('l j F Y').($case->hearing_time ? ' at '.\Illuminate\Support\Str::of($case->hearing_time)->limit(5, '') : '').', '.$case->hearing_venue : null;
    @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $case->number }}</span>
        <span class="badge {{ $case->status->badgeClasses() }}">{{ $subject ? $case->status->officerLabel() : $case->status->label() }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $case->category->label() }}</span>
        <span class="badge bg-red-50 text-red-800">Confidential</span>
        <div class="ml-auto flex flex-wrap gap-2">
            <a href="{{ route('hr.discipline.letter', [$case, 'query']) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Query letter</a>
            @if($case->penalty)<a href="{{ route('hr.discipline.letter', [$case, 'decision']) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Decision letter</a>@endif
            @if($case->appeal_outcome)<a href="{{ route('hr.discipline.letter', [$case, 'appeal']) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Appeal letter</a>@endif
        </div>
    </div>

    @if($whole && $staffStatus)
        <div class="mb-4 rounded-md border border-gold-300 bg-gold-50 px-4 py-2 text-sm text-gold-900">The staff record now shows this officer as {{ strtolower($staffStatus) }}.</div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Query</h2></div>
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">To</dt><dd>{{ trim(($case->staff?->title ? $case->staff->title.' ' : '').$case->staff?->displayName()) }}
                        <div class="text-xs text-gray-500">{{ $case->staff?->file_number }} · {{ $case->staff?->designation }}</div></dd></div>
                    <div><dt class="text-gray-500">Department</dt><dd>{{ $case->directorate?->name }}@if($case->department)<div class="text-xs text-gray-500">{{ $case->department->name }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Issued by</dt><dd>{{ $case->issuer?->name }}<div class="text-xs text-gray-500">{{ $case->created_at->format('j M Y, H:i') }}</div></dd></div>
                    <div><dt class="text-gray-500">Reply by</dt><dd @class(['font-medium text-red-700' => $case->isReplyOverdue()])>{{ $case->reply_due_on->format('j M Y') }}{{ $case->isReplyOverdue() ? ' (overdue)' : '' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">What happened</dt><dd class="whitespace-pre-line">{{ $case->allegation }}</dd></div>
                </dl>
            </section>

            @if($case->reply)
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Reply</h2>
                        <span class="text-xs text-gray-500">{{ $case->replied_at?->format('j M Y, H:i') }}{{ $case->reply_recorded_by ? ' · given on paper' : '' }}</span></div>
                    <div class="card-body whitespace-pre-line text-sm">{{ $case->reply }}</div>
                </section>
            @endif

            @if($whole && $case->consideration)
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Consideration <span class="badge ml-1 bg-gray-100 text-gray-700">Internal</span></h2>
                        <span class="text-xs text-gray-500">{{ $case->considerer?->name }}, {{ $case->considered_at?->format('j M Y') }}</span></div>
                    <div class="card-body space-y-1 text-sm"><p class="whitespace-pre-line">{{ $case->consideration }}</p>
                        @if($case->recommended_penalty && ! $case->panel_report)<p class="text-gray-600">Proposed: <span class="font-medium">{{ $case->recommended_penalty->label() }}</span></p>@endif</div>
                </section>
            @endif

            @if($case->panel_chair_id)
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Disciplinary panel</h2></div>
                    <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                        <div class="sm:col-span-2"><dt class="text-gray-500">Hearing</dt><dd class="font-medium">{{ $when }}</dd></div>
                        @if($whole)
                            <div><dt class="text-gray-500">Chair</dt><dd>{{ $case->chair?->name }}</dd></div>
                            <div><dt class="text-gray-500">Members</dt><dd>{{ $case->panel->pluck('name')->implode(', ') ?: '—' }}</dd></div>
                        @endif
                    </dl>
                    @if($whole && $case->panel_report)
                        <div class="border-t border-gray-100 px-4 py-3 text-sm">
                            <p class="font-medium">Report of the panel <span class="badge ml-1 bg-gray-100 text-gray-700">Internal</span></p>
                            <p class="mt-1 whitespace-pre-line">{{ $case->panel_report }}</p>
                            <p class="mt-1 text-gray-600">Recommends: <span class="font-medium">{{ $case->recommended_penalty?->label() }}</span> · {{ $case->panel_reported_at?->format('j M Y') }}</p>
                        </div>
                    @endif
                </section>
            @endif

            @if($case->penalty)
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Decision</h2>
                        <span class="text-xs text-gray-500">{{ $case->decider?->name }}, {{ $case->decided_at?->format('j M Y') }}</span></div>
                    <div class="card-body space-y-1 text-sm">
                        <p class="text-base font-semibold">{{ $case->penalty->label() }}</p>
                        <p class="whitespace-pre-line">{{ $case->decision }}</p>
                        @if($case->appeal_due_on && $s === 'decided')<p class="text-gray-600">Any appeal to the Executive Chairman by {{ $case->appeal_due_on->format('j M Y') }}.</p>@endif
                    </div>
                </section>
            @endif

            @if($case->appeal)
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Appeal</h2>
                        <span class="text-xs text-gray-500">{{ $case->appealed_at?->format('j M Y') }}</span></div>
                    <div class="card-body space-y-2 text-sm"><p class="whitespace-pre-line">{{ $case->appeal }}</p>
                        @if($case->appeal_outcome)
                            <div class="border-t border-gray-100 pt-2">
                                <p class="font-semibold">{{ \App\Models\DisciplinaryCase::APPEAL_OUTCOMES[$case->appeal_outcome] }}{{ $case->appeal_penalty ? ': '.$case->appeal_penalty->label() : '' }}</p>
                                <p class="whitespace-pre-line">{{ $case->appeal_decision }}</p>
                                <p class="text-xs text-gray-500">{{ $case->appealDecider?->name }}, {{ $case->appeal_decided_at?->format('j M Y') }}</p>
                            </div>
                        @endif</div>
                </section>
            @endif

            @if($papers->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Papers</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($papers as $p)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('hr.discipline.attachment', [$case, $p]) }}" class="text-brand-700 hover:underline">{{ $p->original_name }}</a>
                                <span class="text-xs text-gray-500">{{ ['query' => 'With the query', 'reply' => 'With the reply', 'panel' => 'Panel papers', 'appeal' => 'With the appeal', 'note' => 'With a note'][$p->category] ?? '' }} · {{ $p->created_at->format('j M Y') }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Trail</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @forelse($events as $e)
                        <li @class(['flex gap-3 px-4 py-2.5', 'bg-gray-50' => $e->kind === 'comment'])><span class="w-32 shrink-0 text-gray-500">{{ $e->created_at->format('j M Y, H:i') }}</span>
                            <div class="min-w-0">@if($e->kind === 'comment')<span class="badge mr-1 bg-gray-100 text-gray-700">Message</span>@endif
                                @if($whole && $e->internal)<span class="badge mr-1 bg-purple-50 text-purple-800">Internal</span>@endif<span class="whitespace-pre-line">{{ $e->body }}</span>
                                <div class="text-xs text-gray-500">{{ $e->user?->name ?? 'e-Office' }}</div></div></li>
                    @empty
                        <li class="px-4 py-3 text-gray-500">Nothing yet.</li>
                    @endforelse
                </ol>
            </section>

            @if($can['comment'])
                <form method="POST" action="{{ route('hr.discipline.comment', $case) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <label for="body" class="form-label">{{ $subject ? 'Write to the discipline officers' : 'Write an internal note (the officer does not see it)' }}</label>
                    <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <div><button class="btn-secondary btn-sm">Send</button></div>
                </form>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($whole)
                <section class="card card-body text-sm">
                    <dl class="space-y-1">
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Officer</dt><dd class="text-right">{{ $case->staff?->displayName() }}<div class="text-xs text-gray-500">{{ $case->staff?->rank?->label() }}</div></dd></div>
                        @if($case->decision_level)<div class="flex justify-between gap-3"><dt class="text-gray-500">Decided by</dt><dd class="text-right">{{ ucfirst(\App\Models\DisciplinaryCase::levelLabel($case->decision_level)) }}</dd></div>@endif
                        @if($case->closed_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Closed</dt><dd>{{ $case->closed_at->format('j M Y') }}</dd></div>@endif
                    </dl>
                    @can('view', $case->staff)<a href="{{ route('hr.staff.show', $case->staff) }}" class="mt-2 inline-block text-brand-700 hover:underline">Staff record</a>@endcan
                </section>
            @endif

            @if($subject && $s === 'query')
                <section class="card card-body border-gold-300 bg-gold-50 text-sm text-gold-900">You are asked to explain in writing, by {{ $case->reply_due_on->format('j M Y') }}, why disciplinary action should not be taken against you.</section>
            @endif

            @if($can['reply'])
                <form method="POST" action="{{ route('hr.discipline.reply', $case) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $subject ? 'Your reply' : 'Record a reply given on paper' }}</p>
                    <textarea name="reply" rows="6" required maxlength="10000" aria-label="Reply" class="form-input">{{ old('reply') }}</textarea>
                    @error('reply')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <button class="btn-primary btn-sm">{{ $subject ? 'Send the reply' : 'Record the reply' }}</button>
                </form>
            @endif

            @if($can['consider'])
                <form method="POST" action="{{ route('hr.discipline.consider', $case) }}" class="card card-body space-y-2 text-sm" x-data="{ o: @jsv((string) old('outcome', $s === 'query' ? 'decide' : 'close')) }">@csrf
                    <p class="font-semibold">{{ $s === 'query' ? 'No reply by the date given' : 'Consider the reply' }}</p>
                    @if($s !== 'query')<label class="flex items-center gap-2"><input type="radio" name="outcome" value="close" x-model="o"> Accept the reply: no further action</label>@endif
                    <label class="flex items-center gap-2"><input type="radio" name="outcome" value="decide" x-model="o"> Send for a decision</label>
                    <label class="flex items-center gap-2"><input type="radio" name="outcome" value="panel" x-model="o"> Refer to a disciplinary panel</label>
                    <div x-show="o === 'decide'"><label for="c-penalty" class="form-label">Penalty proposed</label>
                        <select id="c-penalty" name="penalty" class="form-input"><option value="">Choose…</option>
                            @foreach($penaltyOptions as $p)<option value="{{ $p->value }}" @selected(old('penalty') === $p->value)>{{ $p->label() }}</option>@endforeach</select>
                        <p class="mt-1 text-xs text-gray-500">Minor penalties are decided by the head of Human Capital Management; anything more, and any case on an officer of Director rank or above, by the Executive Chairman.</p></div>
                    @error('penalty')<p class="form-error">{{ $message }}</p>@enderror
                    <textarea name="note" rows="3" required maxlength="3000" placeholder="Your view of the case (internal)" aria-label="Note" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror @error('outcome')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @endif

            @if($can['panel'])
                <form method="POST" action="{{ route('hr.discipline.panel', $case) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $case->panel_chair_id ? 'Change the panel or the hearing' : 'Set up the panel' }}</p>
                    <div><label class="form-label">Chair</label><x-picker name="chair_id" :options="$userOptions" :selected="old('chair_id', $case->panel_chair_id)" />@error('chair_id')<p class="form-error">{{ $message }}</p>@enderror</div>
                    <div><label class="form-label">Members</label><x-picker name="members" :options="$userOptions" :selected="old('members', $case->panel->pluck('id')->all())" multiple />@error('members')<p class="form-error">{{ $message }}</p>@enderror</div>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="hearing_on" class="form-label">Hearing date</label><input id="hearing_on" name="hearing_on" type="date" required value="{{ old('hearing_on', $case->hearing_on?->toDateString()) }}" class="form-input"></div>
                        <div><label for="hearing_time" class="form-label">Time</label><input id="hearing_time" name="hearing_time" type="time" value="{{ old('hearing_time', $case->hearing_time ? substr($case->hearing_time, 0, 5) : '10:00') }}" class="form-input"></div>
                    </div>
                    @error('hearing_on')<p class="form-error">{{ $message }}</p>@enderror
                    <div><label for="hearing_venue" class="form-label">Venue</label><input id="hearing_venue" name="hearing_venue" required maxlength="200" value="{{ old('hearing_venue', $case->hearing_venue ?? 'HCMD Conference Room') }}" class="form-input">@error('hearing_venue')<p class="form-error">{{ $message }}</p>@enderror</div>
                    <p class="text-xs text-gray-500">The members and the officer are told; the officer is invited to the hearing.</p>
                    <button class="btn-primary btn-sm">Save the panel</button>
                </form>
            @endif

            @if($can['report'])
                <form method="POST" action="{{ route('hr.discipline.panel-report', $case) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Report of the panel</p>
                    <textarea name="report" rows="6" required maxlength="10000" placeholder="Findings after the hearing" aria-label="Report" class="form-input">{{ old('report') }}</textarea>
                    @error('report')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="r-penalty" class="form-label">The panel recommends</label>
                    <select id="r-penalty" name="penalty" required class="form-input"><option value="">Choose…</option>
                        @foreach($penaltyOptions as $p)<option value="{{ $p->value }}" @selected(old('penalty') === $p->value)>{{ $p->label() }}</option>@endforeach</select>
                    @error('penalty')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <button class="btn-primary btn-sm">Send for a decision</button>
                </form>
            @endif

            @if($can['decide'])
                <form method="POST" action="{{ route('hr.discipline.decide', $case) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Decide</p>
                    @if($case->recommended_penalty)<p class="text-gray-600">{{ $case->panel_report ? 'The panel recommends' : 'Proposed' }}: <span class="font-medium">{{ $case->recommended_penalty->label() }}</span></p>@endif
                    <select name="penalty" required aria-label="Decision" class="form-input">
                        @foreach($penaltyOptions as $p)<option value="{{ $p->value }}" @selected(old('penalty', $case->recommended_penalty?->value) === $p->value)>{{ $p->label() }}</option>@endforeach</select>
                    @if($minorOnly)<p class="text-xs text-gray-500">You decide the minor penalties (up to a reprimand). Choose anything heavier and the case goes to the Executive Chairman with your recommendation.</p>@endif
                    @error('penalty')<p class="form-error">{{ $message }}</p>@enderror
                    <textarea name="decision" rows="4" required maxlength="5000" placeholder="The decision and the reasons (the officer sees this)" aria-label="Decision and reasons" class="form-input">{{ old('decision') }}</textarea>
                    @error('decision')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record the decision</button>
                </form>
            @endif

            @if($can['appeal'])
                <form method="POST" action="{{ route('hr.discipline.appeal', $case) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $subject ? 'Appeal to the Executive Chairman' : 'Record an appeal given on paper' }}</p>
                    <p class="text-xs text-gray-500">By {{ $case->appeal_due_on->format('j M Y') }}.</p>
                    <textarea name="appeal" rows="5" required maxlength="10000" placeholder="Grounds of the appeal" aria-label="Appeal" class="form-input">{{ old('appeal') }}</textarea>
                    @error('appeal')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <button class="btn-primary btn-sm">Send the appeal</button>
                </form>
            @endif

            @if($can['appealDecision'])
                <form method="POST" action="{{ route('hr.discipline.appeal-decision', $case) }}" class="card card-body space-y-2 text-sm" x-data="{ o: @jsv((string) old('outcome', 'upheld')) }">@csrf
                    <p class="font-semibold">Decide the appeal</p>
                    @foreach(\App\Models\DisciplinaryCase::APPEAL_OUTCOMES as $v => $l)<label class="flex items-center gap-2"><input type="radio" name="outcome" value="{{ $v }}" x-model="o"> {{ $l }}</label>@endforeach
                    <div x-show="o === 'varied'"><select name="penalty" aria-label="New penalty" class="form-input"><option value="">New penalty…</option>
                        @foreach($penaltyOptions as $p)<option value="{{ $p->value }}" @selected(old('penalty') === $p->value)>{{ $p->label() }}</option>@endforeach</select></div>
                    @error('penalty')<p class="form-error">{{ $message }}</p>@enderror
                    <textarea name="note" rows="4" required maxlength="5000" placeholder="Reasons (the officer sees this)" aria-label="Reasons" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @endif

            @if($can['withdraw'])
                <form method="POST" action="{{ route('hr.discipline.withdraw', $case) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Withdraw the query</p>
                    <textarea name="note" rows="2" required maxlength="2000" placeholder="Why" aria-label="Why it is withdrawn" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm" data-confirm="Withdraw this query?">Withdraw</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
