<x-app-layout :title="$case->number">
    <x-slot name="header">{{ $case->title }}</x-slot>
    @include('intelligence.nav')
    @include('intelligence.partials.marking')
    @php $live = $case->status->isLive(); $st = $case->status->value; @endphp

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 text-sm text-gray-600">
                        <p class="font-mono text-xs text-gray-500">{{ $case->number }}</p>
                        <p>{{ $kinds[$case->kind] ?? $case->kind }} · risk {{ strtolower($risks[$case->risk] ?? $case->risk) }} · opened by {{ $case->opener->name }} on {{ $case->created_at->format('j M Y') }}</p>
                    </div>
                    <div class="text-right text-sm">
                        <span class="badge {{ $case->status->badgeClasses() }}">{{ $case->status->label() }}</span>
                        @if($case->urgency->value !== 'normal')<span class="badge {{ $case->urgency->badgeClasses() }}">{{ $case->urgency->label() }}</span>@endif
                        @if($case->target_on && $live)<div @class(['mt-1', 'font-semibold text-red-700' => $case->isOverdue()])>Target {{ $case->target_on->format('j M Y') }}</div>@endif
                    </div>
                </div>
                <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs uppercase text-gray-500">About</dt><dd>{{ $case->subjectLine() }}</dd></div>
                    @if($case->subjectUser)<div><dt class="text-xs uppercase text-gray-500">Member of staff</dt><dd>{{ $case->subjectUser->name }}{{ $case->subjectUser->staff_id ? ' ('.$case->subjectUser->staff_id.')' : '' }}</dd></div>@endif
                    @if($case->source)<div><dt class="text-xs uppercase text-gray-500">Source</dt><dd>{{ $case->source }}</dd></div>@endif
                </dl>
                <div class="mt-4 whitespace-pre-line text-sm text-gray-800">{{ $case->summary }}</div>
                @if($case->tip)
                    <div class="mt-4 rounded bg-gold-50 px-3 py-2 text-sm">
                        <p class="font-medium">From information {{ $case->tip->number }}, given by {{ $reporterName }} on {{ $case->tip->created_at->format('j M Y') }}</p>
                        <p class="mt-1 whitespace-pre-line text-gray-700">{{ $case->tip->details }}</p>
                        @foreach($case->tip->attachments as $f)<a href="{{ route('intelligence.cases.paper', [$case, $f]) }}" class="mr-2 mt-1 inline-flex items-center gap-1 text-brand-700 hover:underline"><x-icon name="document" class="h-4 w-4" /> {{ $f->original_name }}</a>@endforeach
                    </div>
                @endif
                @if($case->attachments->isNotEmpty())
                    <ul class="mt-3 flex flex-wrap gap-2 text-sm">@foreach($case->attachments as $f)<li><a href="{{ route('intelligence.cases.paper', [$case, $f]) }}" class="inline-flex items-center gap-1 rounded border border-gray-200 px-2 py-1 text-brand-700 hover:bg-gray-50"><x-icon name="document" class="h-4 w-4" /> {{ $f->original_name }}</a></li>@endforeach</ul>
                @endif
                @if($st === 'closed')
                    <div class="mt-4 rounded border border-gray-200 bg-gray-50 px-3 py-2 text-sm">
                        <p><strong>Closed: {{ $case->outcome?->label() }}</strong>, by {{ $case->closer?->name }} on {{ $case->closed_at?->format('j M Y') }}</p>
                        <p class="mt-1 whitespace-pre-line text-gray-700">{{ $case->outcome_note }}</p>
                    </div>
                @endif
            </section>

            {{-- Moving the case along --}}
            @if(($leads && in_array($st, ['open', 'investigating'], true)) || ($manages && $st !== 'closed') || ($manages && $st === 'closed'))
                <section class="card border-l-4 border-gold-400 p-5" id="steps">
                    <h2 class="font-semibold">Next step</h2>
                    @if($leads && $st === 'open')
                        <form method="POST" action="{{ route('intelligence.cases.step', $case) }}" class="mt-3">@csrf<button name="step" value="start" class="btn-primary btn-sm">Start the investigation</button></form>
                    @endif
                    @if($leads && in_array($st, ['open', 'investigating'], true))
                        <form method="POST" action="{{ route('intelligence.cases.step', $case) }}" class="mt-3 space-y-2">
                            @csrf
                            <label for="rv_note" class="form-label">Send for review: what was found and what you recommend</label>
                            <textarea id="rv_note" name="note" rows="3" maxlength="5000" class="form-input"></textarea>
                            <button name="step" value="review" class="btn-secondary btn-sm">Send for review</button>
                        </form>
                    @endif
                    @if($manages && $st === 'review')
                        <p class="mt-2 text-sm text-gray-600">The lead officer has sent this case for review. Close it with the outcome, or return it for more work.</p>
                    @endif
                    @if($manages && $st !== 'closed')
                        <form method="POST" action="{{ route('intelligence.cases.step', $case) }}" class="mt-3 space-y-2 rounded-md bg-gray-50 p-3">
                            @csrf
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div>
                                    <label for="outcome" class="form-label">Outcome (to close)</label>
                                    <select id="outcome" name="outcome" class="form-input"><option value="">Choose…</option>@foreach($outcomes as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                                    @error('outcome')<p class="form-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="mg_note" class="form-label">Note</label>
                                    <textarea id="mg_note" name="note" rows="2" maxlength="5000" class="form-input"></textarea>
                                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button name="step" value="close" class="btn-primary btn-sm">Close the case</button>
                                @if($st === 'review')<button name="step" value="return" class="btn-secondary btn-sm">Return for more work</button>@endif
                                @if($live)<button name="step" value="shelve" class="btn-secondary btn-sm">Shelve</button>@endif
                                @if($st === 'shelved')<button name="step" value="resume" class="btn-secondary btn-sm">Resume</button>@endif
                            </div>
                        </form>
                    @endif
                    @if($manages && $st === 'closed')
                        <form method="POST" action="{{ route('intelligence.cases.step', $case) }}" class="mt-3 flex flex-wrap items-center gap-2">
                            @csrf
                            <label for="ro_note" class="sr-only">Why reopen</label>
                            <input id="ro_note" name="note" maxlength="5000" class="form-input min-w-0 flex-1" placeholder="Why it is reopened">
                            <button name="step" value="reopen" class="btn-secondary btn-sm">Reopen</button>
                        </form>
                    @endif
                </section>
            @endif

            {{-- Evidence --}}
            <section class="card" id="evidence">
                <div class="card-header flex items-center justify-between"><h2 class="font-semibold">Evidence</h2><span class="text-xs text-gray-500">{{ $case->evidence->count() }} item(s)</span></div>
                @if($case->evidence->isNotEmpty())
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th>No.</th><th>Item</th><th>Collected</th><th>Held by</th><th>Status</th></tr></thead>
                        <tbody>@foreach($case->evidence as $ev)
                            <tr>
                                <td class="whitespace-nowrap font-mono text-xs">{{ $ev->number }}</td>
                                <td><a href="{{ route('intelligence.evidence.show', [$case, $ev]) }}" class="font-medium text-brand-800 hover:underline">{{ $ev->title }}</a><div class="text-xs text-gray-500">{{ $ev->kindLabel() }}{{ $ev->attachments->isNotEmpty() ? ' · '.$ev->attachments->count().' file(s)' : '' }}</div></td>
                                <td class="text-sm">{{ $ev->collected_on->format('j M Y') }}</td>
                                <td class="text-sm">{{ $ev->holderName() }}</td>
                                <td><span class="badge bg-gray-100 text-gray-700">{{ $ev->statusLabel() }}</span></td>
                            </tr>
                        @endforeach</tbody>
                    </table></div>
                @else
                    <p class="px-5 py-4 text-sm text-gray-500">No evidence logged yet.</p>
                @endif
                @if($contributes)
                    <details class="border-t border-gray-100 px-5 py-3" @if($errors->hasAny(['kind', 'collected_on'])) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-brand-700">Log evidence</summary>
                        <form method="POST" action="{{ route('intelligence.evidence.store', $case) }}" enctype="multipart/form-data" class="mt-3 space-y-3">
                            @csrf
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div><label for="ev_kind" class="form-label">Kind</label><select id="ev_kind" name="kind" class="form-input">@foreach($evidenceKinds as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                                <div class="sm:col-span-2"><label for="ev_title" class="form-label">What it is</label><input id="ev_title" name="title" maxlength="200" required class="form-input"></div>
                                <div><label for="ev_on" class="form-label">Collected on</label><input id="ev_on" type="date" name="collected_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required class="form-input">@error('collected_on')<p class="form-error">{{ $message }}</p>@enderror</div>
                                <div><label for="ev_source" class="form-label">From whom or where</label><input id="ev_source" name="source" maxlength="200" class="form-input"></div>
                                <div><label for="ev_loc" class="form-label">Kept at (physical items)</label><input id="ev_loc" name="location" maxlength="200" class="form-input"></div>
                            </div>
                            <div><label for="ev_desc" class="form-label">Description</label><textarea id="ev_desc" name="description" rows="2" maxlength="5000" class="form-input"></textarea></div>
                            <div><label for="ev_files" class="form-label">Files (scans, photographs, recordings)</label><input id="ev_files" type="file" name="papers[]" multiple class="form-input"></div>
                            <button class="btn-primary btn-sm">Log it</button>
                            <p class="form-help">You are recorded as having received it; record each handing over on the item's page.</p>
                        </form>
                    </details>
                @endif
            </section>

            {{-- Field reports --}}
            <section class="card" id="reports">
                <div class="card-header"><h2 class="font-semibold">Field reports</h2></div>
                <div class="divide-y divide-gray-100">
                    @forelse($case->reports as $r)
                        <article class="px-5 py-4 text-sm">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div><span class="font-mono text-xs text-gray-500">{{ $r->number }}</span> <strong>{{ $r->title }}</strong>
                                    <div class="text-xs text-gray-500">{{ $r->report_on->format('j M Y') }}{{ $r->location ? ', '.$r->location : '' }} · {{ $r->author->name }}</div></div>
                                <span @class(['badge', 'bg-sky-100 text-sky-800' => $r->status === 'submitted', 'bg-green-100 text-green-800' => $r->status === 'accepted', 'bg-red-100 text-red-800' => $r->status === 'returned'])>{{ \App\Models\IntelReport::STATUSES[$r->status] }}</span>
                            </div>
                            <p class="mt-2 text-xs font-semibold uppercase text-gray-500">What was done</p><p class="whitespace-pre-line">{{ $r->activity }}</p>
                            <p class="mt-2 text-xs font-semibold uppercase text-gray-500">Observations</p><p class="whitespace-pre-line">{{ $r->observations }}</p>
                            @if($r->recommendation)<p class="mt-2 text-xs font-semibold uppercase text-gray-500">Recommendation</p><p class="whitespace-pre-line">{{ $r->recommendation }}</p>@endif
                            @foreach($r->attachments as $f)<a href="{{ route('intelligence.cases.paper', [$case, $f]) }}" class="mr-2 mt-2 inline-flex items-center gap-1 text-brand-700 hover:underline"><x-icon name="document" class="h-4 w-4" /> {{ $f->original_name }}</a>@endforeach
                            @if($r->reviewed_at)<p class="mt-2 text-xs text-gray-500">{{ ucfirst($r->status) }} by {{ $r->reviewer?->name }} on {{ $r->reviewed_at->format('j M Y') }}{{ $r->review_note ? ': '.$r->review_note : '' }}</p>@endif
                            @if($manages && $r->status === 'submitted')
                                <form method="POST" action="{{ route('intelligence.reports.review', [$case, $r]) }}" class="mt-3 flex flex-wrap items-center gap-2">
                                    @csrf
                                    <label for="rn{{ $r->id }}" class="sr-only">Note</label>
                                    <input id="rn{{ $r->id }}" name="review_note" maxlength="500" class="form-input min-w-0 flex-1" placeholder="Note (needed to return it)">
                                    <button name="decision" value="accept" class="btn-primary btn-sm">Accept</button>
                                    <button name="decision" value="return" class="btn-secondary btn-sm">Return</button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <p class="px-5 py-4 text-sm text-gray-500">No field reports yet.</p>
                    @endforelse
                </div>
                @error('review_note')<p class="form-error px-5 pb-3">{{ $message }}</p>@enderror
                @if($contributes)
                    <details class="border-t border-gray-100 px-5 py-3" @if($errors->hasAny(['activity', 'observations', 'report_on'])) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-brand-700">Write a field report</summary>
                        <form method="POST" action="{{ route('intelligence.reports.store', $case) }}" enctype="multipart/form-data" class="mt-3 space-y-3">
                            @csrf
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div class="sm:col-span-2"><label for="fr_title" class="form-label">Title</label><input id="fr_title" name="title" maxlength="200" required class="form-input"></div>
                                <div><label for="fr_on" class="form-label">Date</label><input id="fr_on" type="date" name="report_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required class="form-input"></div>
                            </div>
                            <div><label for="fr_loc" class="form-label">Where</label><input id="fr_loc" name="location" maxlength="200" class="form-input"></div>
                            <div><label for="fr_act" class="form-label">What was done</label><textarea id="fr_act" name="activity" rows="3" maxlength="10000" required class="form-input"></textarea></div>
                            <div><label for="fr_obs" class="form-label">Observations</label><textarea id="fr_obs" name="observations" rows="3" maxlength="10000" required class="form-input"></textarea></div>
                            <div><label for="fr_rec" class="form-label">Recommendation (optional)</label><textarea id="fr_rec" name="recommendation" rows="2" maxlength="5000" class="form-input"></textarea></div>
                            <div><label for="fr_files" class="form-label">Papers (optional)</label><input id="fr_files" type="file" name="papers[]" multiple class="form-input"></div>
                            <button class="btn-primary btn-sm">Submit the report</button>
                        </form>
                    </details>
                @endif
            </section>

            {{-- Findings --}}
            <section class="card" id="findings">
                <div class="card-header"><h2 class="font-semibold">Findings</h2></div>
                <div class="divide-y divide-gray-100">
                    @forelse($case->findings as $f)
                        <article class="px-5 py-4 text-sm">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <strong>{{ $f->title }}</strong>
                                <span>
                                    <span class="badge bg-gray-100 text-gray-700">{{ \App\Models\IntelFinding::SEVERITIES[$f->severity] ?? $f->severity }}</span>
                                    <span @class(['badge', 'bg-sky-100 text-sky-800' => $f->status === 'open', 'bg-green-100 text-green-800' => $f->status === 'substantiated', 'bg-gray-200 text-gray-700' => $f->status === 'unsubstantiated'])>{{ \App\Models\IntelFinding::STATUSES[$f->status] }}</span>
                                </span>
                            </div>
                            <p class="mt-1 whitespace-pre-line">{{ $f->description }}</p>
                            @if($f->recommendation)<p class="mt-1 text-gray-700"><em>Recommendation:</em> {{ $f->recommendation }}</p>@endif
                            @if($f->evidence_ids)<p class="mt-1 text-xs text-gray-500">Evidence: {{ $case->evidence->whereIn('id', $f->evidence_ids)->pluck('number')->join(', ') }}</p>@endif
                            <p class="mt-1 text-xs text-gray-500">Recorded by {{ $f->recorder->name }}{{ $f->decided_at ? '; decided by '.$f->decider?->name.' on '.$f->decided_at->format('j M Y') : '' }}</p>
                            @if($manages && $f->status === 'open' && $live)
                                <form method="POST" action="{{ route('intelligence.findings.decide', [$case, $f]) }}" class="mt-2 flex gap-2">@csrf
                                    <button name="status" value="substantiated" class="btn-secondary btn-sm">Substantiated</button>
                                    <button name="status" value="unsubstantiated" class="btn-secondary btn-sm">Not substantiated</button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <p class="px-5 py-4 text-sm text-gray-500">No findings yet.</p>
                    @endforelse
                </div>
                @if($contributes)
                    <details class="border-t border-gray-100 px-5 py-3" @if($errors->hasAny(['description', 'severity', 'evidence_ids'])) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-brand-700">Record a finding</summary>
                        <form method="POST" action="{{ route('intelligence.findings.store', $case) }}" class="mt-3 space-y-3">
                            @csrf
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div class="sm:col-span-2"><label for="fd_title" class="form-label">Finding</label><input id="fd_title" name="title" maxlength="200" required class="form-input"></div>
                                <div><label for="fd_sev" class="form-label">Seriousness</label><select id="fd_sev" name="severity" class="form-input">@foreach(\App\Models\IntelFinding::SEVERITIES as $v => $l)<option value="{{ $v }}" @selected($v === 'medium')>{{ $l }}</option>@endforeach</select></div>
                            </div>
                            <div><label for="fd_desc" class="form-label">Details</label><textarea id="fd_desc" name="description" rows="3" maxlength="10000" required class="form-input"></textarea></div>
                            <div><label for="fd_rec" class="form-label">Recommendation (optional)</label><textarea id="fd_rec" name="recommendation" rows="2" maxlength="5000" class="form-input"></textarea></div>
                            @if($case->evidence->isNotEmpty())
                                <fieldset><legend class="form-label">Backed by</legend>
                                    <div class="mt-1 flex flex-wrap gap-3 text-sm">@foreach($case->evidence as $ev)<label class="inline-flex items-center gap-1"><input type="checkbox" name="evidence_ids[]" value="{{ $ev->id }}" class="rounded border-gray-300"> {{ $ev->number }} {{ \Illuminate\Support\Str::limit($ev->title, 40) }}</label>@endforeach</div>
                                </fieldset>
                            @endif
                            @error('evidence_ids')<p class="form-error">{{ $message }}</p>@enderror
                            <button class="btn-primary btn-sm">Record it</button>
                        </form>
                    </details>
                @endif
            </section>

            {{-- Escalations --}}
            <section class="card" id="escalations">
                <div class="card-header"><h2 class="font-semibold">Escalations</h2></div>
                <div class="divide-y divide-gray-100">
                    @forelse($case->escalations as $e)
                        <article class="px-5 py-4 text-sm">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div><strong>To {{ $e->toName() }}</strong>{{ $e->reference ? ' · ref. '.$e->reference : '' }}<div class="text-xs text-gray-500">By {{ $e->escalator->name }} on {{ $e->created_at->format('j M Y') }}</div></div>
                                <span @class(['badge', 'bg-gold-100 text-gold-900' => $e->status === 'sent', 'bg-sky-100 text-sky-800' => $e->status === 'acknowledged', 'bg-green-100 text-green-800' => $e->status === 'actioned'])>{{ \App\Models\IntelEscalation::STATUSES[$e->status] }}</span>
                            </div>
                            <p class="mt-1 whitespace-pre-line">{{ $e->reason }}</p>
                            @if($e->response)<p class="mt-2 rounded bg-gray-50 px-3 py-2"><em>Action taken{{ $e->actioned_at ? ' ('.$e->actioned_at->format('j M Y').')' : '' }}:</em> {{ $e->response }}</p>@endif
                            @php $answers = \App\Support\IntelAccess::canAnswerEscalation(auth()->user(), $e) || (! $e->isInternal() && $manages && $e->status !== 'actioned'); @endphp
                            @if($answers)
                                <form method="POST" action="{{ route('intelligence.escalations.answer', [$case, $e]) }}" class="mt-3 space-y-2">
                                    @csrf
                                    @if($e->isInternal() && $e->status === 'sent')<button name="step" value="acknowledge" class="btn-secondary btn-sm">Acknowledge</button>@endif
                                    <label for="resp{{ $e->id }}" class="form-label">{{ $e->isInternal() ? 'What you did' : 'What the body did' }}</label>
                                    <textarea id="resp{{ $e->id }}" name="response" rows="2" maxlength="5000" class="form-input"></textarea>
                                    <button name="step" value="action" class="btn-primary btn-sm">Record the action</button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <p class="px-5 py-4 text-sm text-gray-500">Not escalated.</p>
                    @endforelse
                </div>
                @error('response')<p class="form-error px-5 pb-3">{{ $message }}</p>@enderror
                @if($contributes)
                    <details class="border-t border-gray-100 px-5 py-3" @if($errors->hasAny(['to_user_id', 'to_body', 'reason'])) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-brand-700">Escalate</summary>
                        <form method="POST" action="{{ route('intelligence.escalations.store', $case) }}" class="mt-3 space-y-3">
                            @csrf
                            <fieldset class="flex flex-wrap gap-4 text-sm"><legend class="sr-only">To</legend>
                                <label class="inline-flex items-center gap-1"><input type="radio" name="to" value="staff" checked> A member of staff (given read access)</label>
                                @if($manages)<label class="inline-flex items-center gap-1"><input type="radio" name="to" value="body"> A body outside the Service</label>@endif
                            </fieldset>
                            <div><label class="form-label" for="es_user">Member of staff</label><x-picker name="to_user_id" id="es_user" :options="$people" />@error('to_user_id')<p class="form-error">{{ $message }}</p>@enderror</div>
                            @if($manages)
                                <div><label for="es_body" class="form-label">Body</label><input id="es_body" name="to_body" list="es_bodies" maxlength="150" class="form-input"><datalist id="es_bodies">@foreach($bodies as $b)<option value="{{ $b }}">@endforeach</datalist>@error('to_body')<p class="form-error">{{ $message }}</p>@enderror</div>
                            @endif
                            <div><label for="es_reason" class="form-label">Why, and what is asked</label><textarea id="es_reason" name="reason" rows="3" maxlength="5000" required class="form-input"></textarea></div>
                            <div><label for="es_ref" class="form-label">Letter reference (optional)</label><input id="es_ref" name="reference" maxlength="100" class="form-input"></div>
                            <button class="btn-primary btn-sm">Escalate</button>
                        </form>
                    </details>
                @endif
            </section>

            {{-- Notes and history --}}
            <section class="card" id="history">
                <div class="card-header"><h2 class="font-semibold">Notes and history</h2></div>
                @if($contributes)
                    <form method="POST" action="{{ route('intelligence.cases.note', $case) }}" enctype="multipart/form-data" class="space-y-2 border-b border-gray-100 px-5 py-3">
                        @csrf
                        <label for="nt_body" class="sr-only">Note</label>
                        <textarea id="nt_body" name="body" rows="2" maxlength="5000" class="form-input" placeholder="A note for the case file">{{ old('body') }}</textarea>
                        @error('body')<p class="form-error">{{ $message }}</p>@enderror
                        <div class="flex flex-wrap items-center gap-2"><label for="nt_files" class="sr-only">Papers</label><input id="nt_files" type="file" name="papers[]" multiple class="form-input min-w-0 flex-1"><button class="btn-secondary btn-sm">Add</button></div>
                    </form>
                @endif
                <ol class="divide-y divide-gray-100">
                    @foreach($history as $h)
                        <li class="px-5 py-2 text-sm">
                            <span class="font-medium">{{ $h->label() }}</span> · {{ $h->user->name }} <span class="text-xs text-gray-500">{{ $h->created_at->format('j M Y, H:i') }}</span>
                            @if($h->body)<div class="whitespace-pre-line text-gray-700">{{ $h->body }}</div>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="space-y-6">
            <section class="card p-5 text-sm">
                <h2 class="font-semibold">Case</h2>
                <dl class="mt-3 space-y-2">
                    <div><dt class="text-xs uppercase text-gray-500">Marking</dt><dd><span class="badge {{ $case->classification->badgeClasses() }}">{{ $case->classification->label() }}</span><p class="mt-1 text-xs text-gray-500">{{ $case->classification->help() }}</p></dd></div>
                    <div><dt class="text-xs uppercase text-gray-500">Lead officer</dt><dd>{{ $case->lead?->name ?? '–' }}</dd></div>
                </dl>
                @if($manages)
                    <form method="POST" action="{{ route('intelligence.cases.lead', $case) }}" class="mt-3 space-y-2">
                        @csrf
                        <label class="form-label" for="ld_pick">Change the lead</label>
                        <x-picker name="lead_id" id="ld_pick" :options="$officers" placeholder="An intelligence officer…" />
                        @error('lead_id')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Change</button>
                    </form>
                    <a href="{{ route('intelligence.cases.edit', $case) }}" class="btn-secondary btn-sm mt-3">Change details</a>
                @endif
                @if($canPrint)<a href="{{ route('intelligence.cases.brief', $case) }}" class="btn-secondary btn-sm mt-3"><x-icon name="document" class="h-4 w-4" /> Case brief (PDF)</a>@endif
            </section>

            <section class="card p-5 text-sm">
                <h2 class="font-semibold">Who may see it</h2>
                <p class="mt-1 text-xs text-gray-500">Besides those the marking allows. Nobody sees it through a delegation or a P.A. office.</p>
                <ul class="mt-3 divide-y divide-gray-100">
                    @if($case->lead)<li class="py-2"><strong>{{ $case->lead->name }}</strong> <span class="text-xs text-gray-500">lead officer</span></li>@endif
                    @foreach($case->activeMembers as $m)
                        <li class="flex items-start justify-between gap-2 py-2">
                            <div><strong>{{ $m->user->name }}</strong> <span class="text-xs text-gray-500">{{ $m->level === 'contribute' ? 'may add work' : 'may read' }}</span>
                                @if($m->reason)<div class="text-xs text-gray-500">{{ $m->reason }}, by {{ $m->granter->name }}</div>@endif</div>
                            @if($manages)
                                <form method="POST" action="{{ route('intelligence.cases.revoke', [$case, $m]) }}">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline" aria-label="Take away {{ $m->user->name }}'s access">Remove</button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if($manages)
                    <form method="POST" action="{{ route('intelligence.cases.grant', $case) }}" class="mt-3 space-y-2 border-t border-gray-100 pt-3">
                        @csrf
                        <label class="form-label" for="gr_pick">Give access</label>
                        <x-picker name="user_id" id="gr_pick" :options="$people" />
                        @error('user_id')<p class="form-error">{{ $message }}</p>@enderror
                        <label for="gr_level" class="sr-only">Access</label>
                        <select id="gr_level" name="level" class="form-input"><option value="view">May read</option><option value="contribute">May add work</option></select>
                        <label for="gr_reason" class="sr-only">Reason</label>
                        <input id="gr_reason" name="reason" maxlength="300" required class="form-input" placeholder="Why they need it">
                        @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Give access</button>
                    </form>
                @endif
            </section>

            @if($manages)
                <section class="card p-5 text-sm">
                    <h2 class="font-semibold">Who has opened it</h2>
                    <ul class="mt-2 space-y-1">
                        @forelse($viewers as $v)<li>{{ $v->user?->name }} <span class="text-xs text-gray-500">{{ $v->times }} time(s), last {{ \Illuminate\Support\Carbon::parse($v->last_at)->format('j M, H:i') }}</span></li>@empty<li class="text-gray-500">Nobody yet.</li>@endforelse
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</x-app-layout>
