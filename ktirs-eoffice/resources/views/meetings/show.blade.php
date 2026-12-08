@php
    use App\Enums\MeetingStatus as MS;
    $s = $meeting->status;
    $agendaOpen = $runs && in_array($s, [MS::Draft, MS::Called, MS::Held], true);
    $writing = $runs && $s === MS::Held;
    $showMinutes = $s === MS::Approved || (in_array($s, [MS::Held, MS::WithChair], true) && ($runs || $chairs));
    $attendees = $meeting->attendees;
@endphp
<x-app-layout :title="$meeting->number">
    <x-slot name="header">{{ $meeting->title }}</x-slot>
    @include('meetings.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $meeting->number }}</span>
        <span class="badge {{ $s->badgeClasses() }}">{{ $s->label() }}</span>
        @if($meeting->minutesLate())<span class="badge bg-red-100 text-red-800">Minutes late</span>@endif
        <span class="ml-auto flex flex-wrap gap-2">
            @if($s !== MS::Draft)<a href="{{ route('meetings.notice-pdf', $meeting) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Notice and agenda</a>@endif
            @if($s === MS::Approved || ($showMinutes && $s !== MS::Draft))<a href="{{ route('meetings.minutes-pdf', $meeting) }}" class="btn-primary btn-sm"><x-icon name="document" class="h-4 w-4" /> {{ $s === MS::Approved ? 'Minutes' : 'Draft minutes' }}</a>@endif
        </span>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Committee</dt><dd>{{ $meeting->committee->name }}</dd></div>
                    <div><dt class="text-gray-500">When and where</dt><dd>{{ $meeting->starts_at->format('l j M Y, H:i') }}<div class="text-xs text-gray-500">{{ $meeting->venue }}</div></dd></div>
                    <div><dt class="text-gray-500">{{ in_array($s, [MS::Draft, MS::Called], true) ? 'Chair' : 'Chaired by' }}</dt><dd>{{ $meeting->chairman?->name ?? $meeting->committee->chair->name }}</dd></div>
                    <div><dt class="text-gray-500">Secretary</dt><dd>{{ $meeting->committee->secretary->name }}</dd></div>
                    @if($meeting->notice_sent_at)<div><dt class="text-gray-500">Notice sent</dt><dd>{{ $meeting->notice_sent_at->format('j M Y, H:i') }}</dd></div>@endif
                    @if($s === MS::Approved)<div><dt class="text-gray-500">Minutes approved</dt><dd>{{ $meeting->approved_at->format('j M Y') }} · {{ $meeting->approver->name }}
                        @if($meeting->fileItem)<div class="text-xs">Filed in {{ $meeting->fileItem->file?->file_number }}, folio {{ $meeting->fileItem->folio }}</div>@endif</dd></div>@endif
                    @if($s === MS::Cancelled)<div class="sm:col-span-2 rounded-md bg-gray-50 p-3"><dt class="font-medium">Cancelled</dt><dd class="whitespace-pre-line">{{ $meeting->cancel_reason }}</dd></div>@endif
                    @if($meeting->return_note && $s === MS::Held)<div class="sm:col-span-2 rounded-md bg-gold-50 p-3"><dt class="font-medium text-gold-900">Minutes returned by the chair</dt><dd class="whitespace-pre-line">{{ $meeting->return_note }}</dd></div>@endif
                </dl>
            </section>

            {{-- Agenda --}}
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Agenda</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($items as $i => $item)
                        <li class="px-4 py-3">
                            <div class="flex flex-wrap items-start gap-2">
                                <span class="w-6 shrink-0 font-semibold">{{ $i + 1 }}.</span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium">{{ $item->title }}</p>
                                    @if($item->presenter)<p class="text-xs text-gray-500">Presented by {{ $item->presenter->name }}</p>@endif
                                    @if($item->brief)<p class="mt-1 whitespace-pre-line text-gray-700">{{ $item->brief }}</p>@endif
                                    @if($item->attachments->isNotEmpty())
                                        <ul class="mt-1 space-y-0.5">@foreach($item->attachments as $p)<li><a href="{{ route('meetings.items.attachment', [$meeting, $item, $p]) }}" class="text-brand-700 hover:underline"><x-icon name="document" class="inline h-3.5 w-3.5" /> {{ $p->original_name }}</a></li>@endforeach</ul>
                                    @endif
                                </div>
                            </div>
                            @if($agendaOpen)
                                <details class="ml-8 mt-2">
                                    <summary class="cursor-pointer text-xs text-brand-700">Change, add papers or remove</summary>
                                    <form method="POST" action="{{ route('meetings.items.update', [$meeting, $item]) }}" class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-6">@csrf @method('PUT')
                                        <div class="sm:col-span-5"><label class="form-label" for="t{{ $item->id }}">Title</label><input id="t{{ $item->id }}" name="title" required maxlength="255" value="{{ $item->title }}" class="form-input"></div>
                                        <div><label class="form-label" for="p{{ $item->id }}">Order</label><input id="p{{ $item->id }}" name="position" type="number" min="1" max="998" value="{{ min($item->position, 998) }}" @disabled($item->position === 999) class="form-input"></div>
                                        <div class="sm:col-span-6"><label class="form-label" for="b{{ $item->id }}">Brief</label><textarea id="b{{ $item->id }}" name="brief" rows="2" maxlength="5000" class="form-input">{{ $item->brief }}</textarea></div>
                                        <div class="sm:col-span-6"><label class="form-label">Presenter</label><x-picker name="presenter_id" :options="$userOptions" :selected="$item->presenter_id" /></div>
                                        <div class="sm:col-span-6"><button class="btn-secondary btn-sm">Save the item</button></div>
                                    </form>
                                    <form method="POST" action="{{ route('meetings.items.papers', [$meeting, $item]) }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-end gap-2">@csrf
                                        <div class="min-w-0 flex-1"><label class="form-label" for="pp{{ $item->id }}">Papers</label><input id="pp{{ $item->id }}" name="papers[]" type="file" multiple required class="form-input"></div>
                                        <button class="btn-secondary btn-sm">Add papers</button>
                                    </form>
                                    <form method="POST" action="{{ route('meetings.items.destroy', [$meeting, $item]) }}" class="mt-3" onsubmit="return confirm('Take this item off the agenda?')">@csrf @method('DELETE')
                                        <button class="text-xs text-red-700 hover:underline">Take it off the agenda</button>
                                    </form>
                                </details>
                            @elseif($item->presenter_id === auth()->id() && in_array($s, [MS::Draft, MS::Called], true))
                                <form method="POST" action="{{ route('meetings.items.papers', [$meeting, $item]) }}" enctype="multipart/form-data" class="ml-8 mt-2 flex flex-wrap items-end gap-2">@csrf
                                    <div class="min-w-0 flex-1"><label class="form-label" for="pp{{ $item->id }}">Your papers for this item</label><input id="pp{{ $item->id }}" name="papers[]" type="file" multiple required class="form-input"></div>
                                    <button class="btn-secondary btn-sm">Add papers</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ol>
                @error('papers')<p class="form-error px-4">{{ $message }}</p>@enderror @error('papers.*')<p class="form-error px-4">{{ $message }}</p>@enderror
                @if($agendaOpen || $canPropose)
                    <form method="POST" action="{{ route('meetings.items.store', $meeting) }}" enctype="multipart/form-data" class="space-y-2 border-t border-gray-100 p-4 text-sm">@csrf
                        <p class="font-semibold">{{ $agendaOpen ? 'Add an item' : 'Propose an item' }}</p>
                        @unless($agendaOpen)<p class="text-xs text-gray-500">The secretary decides whether it goes on the agenda. You are put down as its presenter.</p>@endunless
                        <div><label for="title" class="form-label">Title</label><input id="title" name="title" required maxlength="255" value="{{ old('title') }}" class="form-input">@error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><label for="brief" class="form-label">Brief (optional)</label><textarea id="brief" name="brief" rows="2" maxlength="5000" class="form-input">{{ old('brief') }}</textarea></div>
                        @if($agendaOpen)<div><label class="form-label">Presenter (optional)</label><x-picker name="presenter_id" :options="$userOptions" :selected="old('presenter_id')" /></div>@endif
                        <div><label for="new_papers" class="form-label">Papers (optional)</label><input id="new_papers" name="papers[]" type="file" multiple class="form-input"></div>
                        <button class="btn-secondary btn-sm">{{ $agendaOpen ? 'Add to the agenda' : 'Propose' }}</button>
                    </form>
                @endif
            </section>

            @if($proposals->isNotEmpty() || $declined->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">{{ $runs ? 'Items proposed by members' : 'Your proposals' }}</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($proposals as $item)
                            <li class="space-y-2 px-4 py-3">
                                <p><span class="font-medium">{{ $item->title }}</span> <span class="badge bg-gold-100 text-gold-900">Proposed</span> <span class="text-xs text-gray-500">by {{ $item->proposer?->name }}</span></p>
                                @if($item->brief)<p class="whitespace-pre-line text-gray-700">{{ $item->brief }}</p>@endif
                                @foreach($item->attachments as $p)<a href="{{ route('meetings.items.attachment', [$meeting, $item, $p]) }}" class="block text-brand-700 hover:underline">{{ $p->original_name }}</a>@endforeach
                                @if($runs)
                                    <form method="POST" action="{{ route('meetings.items.decide', [$meeting, $item]) }}" class="flex flex-wrap items-end gap-2">@csrf
                                        <button name="decision" value="accept" class="btn-primary btn-sm">Put on the agenda</button>
                                        <input name="decline_reason" maxlength="1000" placeholder="Reason, if not" aria-label="Reason for leaving it off" class="form-input min-w-0 flex-1">
                                        <button name="decision" value="decline" class="btn-secondary btn-sm">Leave it off</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                        @foreach($declined as $item)
                            <li class="px-4 py-3"><span class="text-gray-600">{{ $item->title }}</span> <span class="badge bg-gray-100 text-gray-600">Not on the agenda</span>
                                <span class="text-xs text-gray-500">{{ $item->decline_reason }}</span></li>
                        @endforeach
                    </ul>
                    @error('decline_reason')<p class="form-error px-4 pb-3">{{ $message }}</p>@enderror
                </section>
            @endif

            @if($arising->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Matters arising: action points still open</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($arising as $a)
                            <li class="flex flex-wrap justify-between gap-2 px-4 py-2.5">
                                <a href="{{ route('meetings.actions.show', $a) }}" class="min-w-0 flex-1 text-brand-700 hover:underline">{{ \Illuminate\Support\Str::limit($a->description, 140) }}</a>
                                <span class="text-xs text-gray-500">{{ $a->owner->name }} · from {{ $a->meeting->starts_at->format('j M Y') }}</span>
                                <span class="badge {{ $a->stateClasses() }}">{{ $a->stateLabel() }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{-- Attendance --}}
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">{{ in_array($s, [MS::Draft, MS::Called, MS::Cancelled], true) ? 'Who is on the list' : 'Attendance' }} ({{ $attendees->count() }})</h2></div>
                @if($writing)
                    <form method="POST" action="{{ route('meetings.attendance', $meeting) }}" class="text-sm">@csrf
                        <ul class="divide-y divide-gray-100">
                            @foreach($attendees as $a)
                                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                                    <span>{{ $a->user->name }} @if($a->role === 'invited')<span class="text-xs text-gray-500">(invited)</span>@endif</span>
                                    <select name="attendance[{{ $a->user_id }}]" class="form-input w-auto py-1" aria-label="Attendance of {{ $a->user->name }}">
                                        <option value="">Not recorded</option>
                                        @foreach($attendance as $v => $l)<option value="{{ $v }}" @selected(old('attendance.'.$a->user_id, $a->attendance) === $v)>{{ $l }}</option>@endforeach
                                    </select>
                                </li>
                            @endforeach
                        </ul>
                        <div class="flex flex-wrap items-end gap-2 border-t border-gray-100 px-4 py-3">
                            <div><label for="chaired_by" class="form-label">Chaired by</label>
                                <select id="chaired_by" name="chaired_by" class="form-input">@foreach($attendees as $a)<option value="{{ $a->user_id }}" @selected($meeting->chaired_by === $a->user_id)>{{ $a->user->name }}</option>@endforeach</select></div>
                            <button class="btn-secondary btn-sm">Save attendance</button>
                        </div>
                        @error('chaired_by')<p class="form-error px-4 pb-3">{{ $message }}</p>@enderror
                    </form>
                @else
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($attendees as $a)
                            <li class="flex flex-wrap justify-between gap-2 px-4 py-2"><span>{{ $a->user->name }} @if($a->role === 'invited')<span class="text-xs text-gray-500">(invited)</span>@endif</span>
                                @if(! in_array($s, [MS::Draft, MS::Called, MS::Cancelled], true))<span class="text-xs text-gray-600">{{ $a->attendanceLabel() }}</span>@endif</li>
                        @endforeach
                    </ul>
                @endif
                @if($agendaOpen)
                    <form method="POST" action="{{ route('meetings.invite', $meeting) }}" class="space-y-2 border-t border-gray-100 p-4 text-sm">@csrf
                        <label class="form-label">Invite others (not members)</label>
                        <x-picker name="user_ids" :options="$userOptions" :multiple="true" />
                        @error('user_ids')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Invite</button>
                    </form>
                @endif
            </section>

            {{-- Minutes --}}
            @if($writing)
                <form method="POST" action="{{ route('meetings.minutes', $meeting) }}" class="card">@csrf
                    <div class="card-header"><h2 class="font-semibold">Minutes</h2></div>
                    <div class="space-y-5 p-4 text-sm">
                        @foreach($items as $i => $item)
                            <div class="space-y-2">
                                <p class="font-medium">{{ $i + 1 }}. {{ $item->title }}</p>
                                <label for="m{{ $item->id }}" class="form-label">What was discussed</label>
                                <textarea id="m{{ $item->id }}" name="items[{{ $item->id }}][minutes]" rows="4" maxlength="20000" class="form-input">{{ old('items.'.$item->id.'.minutes', $item->minutes) }}</textarea>
                                <label for="d{{ $item->id }}" class="form-label">Decision</label>
                                <textarea id="d{{ $item->id }}" name="items[{{ $item->id }}][decision]" rows="2" maxlength="5000" class="form-input">{{ old('items.'.$item->id.'.decision', $item->decision) }}</textarea>
                            </div>
                        @endforeach
                        @error('minutes')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="border-t border-gray-100 px-4 py-3"><button class="btn-primary btn-sm">Save the minutes</button></div>
                </form>
            @elseif($showMinutes)
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Minutes{{ $s === MS::Approved ? '' : ' (draft)' }}</h2></div>
                    <div class="space-y-4 p-4 text-sm">
                        @foreach($items as $i => $item)
                            <div><p class="font-medium">{{ $i + 1 }}. {{ $item->title }}</p>
                                @if($item->minutes)<p class="mt-1 whitespace-pre-line text-gray-700">{{ $item->minutes }}</p>@endif
                                @if($item->decision)<p class="mt-1"><span class="font-medium">Decision:</span> <span class="whitespace-pre-line">{{ $item->decision }}</span></p>@endif</div>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Action points --}}
            @if($showMinutes || $writing)
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Action points ({{ $meeting->actions->count() }})</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @forelse($meeting->actions as $a)
                            <li class="flex flex-wrap items-start justify-between gap-2 px-4 py-2.5">
                                <div class="min-w-0 flex-1">
                                    @if($s === MS::Approved)<a href="{{ route('meetings.actions.show', $a) }}" class="text-brand-700 hover:underline">{{ $a->description }}</a>@else{{ $a->description }}@endif
                                    <div class="text-xs text-gray-500">{{ $a->owner->name }}@if($a->agenda_item_id) · item: {{ \Illuminate\Support\Str::limit($items->firstWhere('id', $a->agenda_item_id)?->title, 50) }}@endif</div>
                                </div>
                                @if($s === MS::Approved)<span class="badge {{ $a->stateClasses() }}">{{ $a->stateLabel() }}</span>@else<span class="text-xs text-gray-600">Due {{ $a->due_on->format('j M Y') }}</span>@endif
                                @if($writing)
                                    <form method="POST" action="{{ route('meetings.actions.destroy', [$meeting, $a]) }}">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline">Remove</button></form>
                                @endif
                            </li>
                        @empty
                            <li class="px-4 py-4 text-center text-gray-500">No action points{{ $writing ? ' yet' : '' }}.</li>
                        @endforelse
                    </ul>
                    @if($writing)
                        <form method="POST" action="{{ route('meetings.actions.store', $meeting) }}" class="grid grid-cols-1 gap-2 border-t border-gray-100 p-4 text-sm sm:grid-cols-2">@csrf
                            <p class="font-semibold sm:col-span-2">Record an action point</p>
                            <div class="sm:col-span-2"><label for="description" class="form-label">What is to be done</label>
                                <textarea id="description" name="description" rows="2" required maxlength="2000" class="form-input">{{ old('description') }}</textarea>@error('description')<p class="form-error">{{ $message }}</p>@enderror</div>
                            <div><label class="form-label">By whom</label><x-picker name="owner_id" :options="$userOptions" :selected="old('owner_id')" />@error('owner_id')<p class="form-error">{{ $message }}</p>@enderror</div>
                            <div><label for="due_on" class="form-label">Due by</label><input id="due_on" name="due_on" type="date" required value="{{ old('due_on', $defaultDue) }}" min="{{ $meeting->starts_at->toDateString() }}" class="form-input">@error('due_on')<p class="form-error">{{ $message }}</p>@enderror</div>
                            <div class="sm:col-span-2"><label for="agenda_item_id" class="form-label">From item</label>
                                <select id="agenda_item_id" name="agenda_item_id" class="form-input"><option value="">—</option>@foreach($items as $i => $item)<option value="{{ $item->id }}" @selected((int) old('agenda_item_id') === $item->id)>{{ $i + 1 }}. {{ \Illuminate\Support\Str::limit($item->title, 80) }}</option>@endforeach</select></div>
                            <div class="sm:col-span-2"><button class="btn-secondary btn-sm">Record it</button>
                                <span class="text-xs text-gray-500">The owner is told when the minutes are approved.</span></div>
                        </form>
                    @endif
                </section>
            @endif

            @if($history->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">History</h2></div>
                    <ol class="divide-y divide-gray-100 text-sm">
                        @foreach($history as $h)
                            <li class="flex gap-3 px-4 py-2.5"><span class="w-32 shrink-0 text-gray-500">{{ $h->created_at->format('j M Y, H:i') }}</span><div class="min-w-0">{{ $h->description }}<div class="text-xs text-gray-500">{{ $h->causer?->name }}</div></div></li>
                        @endforeach
                    </ol>
                </section>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @error('notice')<p class="rounded-md bg-red-50 p-3 text-sm text-red-800">{{ $message }}</p>@enderror
            @error('held')<p class="rounded-md bg-red-50 p-3 text-sm text-red-800">{{ $message }}</p>@enderror
            @error('send')<p class="rounded-md bg-red-50 p-3 text-sm text-red-800">{{ $message }}</p>@enderror
            @error('approve')<p class="rounded-md bg-red-50 p-3 text-sm text-red-800">{{ $message }}</p>@enderror
            @if($runs && $s === MS::Draft)
                <form method="POST" action="{{ route('meetings.notice', $meeting) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Send the notice</p>
                    <p class="text-gray-600">Everyone on the list is told of the meeting and its agenda. Members can then propose items until it starts.</p>
                    <button class="btn-primary btn-sm">Send the notice</button>
                </form>
            @endif
            @if($runs && in_array($s, [MS::Draft, MS::Called], true))
                <div class="card card-body space-y-2 text-sm">
                    <a href="{{ route('meetings.edit', $meeting) }}" class="btn-secondary btn-sm">Change the date, time or venue</a>
                    @if($meeting->hasStarted())
                        <form method="POST" action="{{ route('meetings.held', $meeting) }}">@csrf
                            <p class="mb-2 text-gray-600">After the meeting, record it as held to take attendance and write the minutes.</p>
                            <button class="btn-primary btn-sm">The meeting was held</button></form>
                    @endif
                </div>
                <form method="POST" action="{{ route('meetings.cancel', $meeting) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Cancel the meeting</p>
                    <label for="cancel_reason" class="form-label">Reason</label>
                    <textarea id="cancel_reason" name="cancel_reason" rows="2" required maxlength="1000" class="form-input"></textarea>
                    @error('cancel_reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Cancel it</button>
                </form>
            @endif
            @if($runs && $s === MS::Held)
                <form method="POST" action="{{ route('meetings.send', $meeting) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Send the minutes for approval</p>
                    <p class="text-gray-600">Once attendance, the minutes of every item and the action points are recorded, send them to {{ $meeting->chairman?->name }}, who chaired.</p>
                    <button class="btn-primary btn-sm">Send to the chair</button>
                </form>
            @endif
            @if($chairs && $s === MS::WithChair)
                <form method="POST" action="{{ route('meetings.approve', $meeting) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Approve the minutes</p>
                    <p class="text-gray-600">Read the draft minutes and action points. On approval they go into {{ $meeting->committee->file?->file_number ?? 'the committee\'s file' }}, everyone on the list is told, and each owner is told of their action points.</p>
                    <button class="btn-primary btn-sm">Approve</button>
                </form>
                <form method="POST" action="{{ route('meetings.return', $meeting) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Return to the secretary</p>
                    <label for="return_note" class="form-label">What to correct</label>
                    <textarea id="return_note" name="return_note" rows="3" required maxlength="2000" class="form-input"></textarea>
                    @error('return_note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Return</button>
                </form>
            @endif
            @if($s === MS::WithChair && ! $chairs)
                <p class="card card-body text-sm text-gray-600">The minutes are with {{ $meeting->chairman?->name }} for approval.</p>
            @endif
        </aside>
    </div>
</x-app-layout>
