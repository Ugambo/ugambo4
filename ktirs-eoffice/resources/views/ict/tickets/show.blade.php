<x-app-layout :title="$ticket->number">
    <x-slot name="header">{{ $ticket->subject }}</x-slot>
    @include('ict.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $ticket->number }}</span>
        <span class="badge {{ $ticket->status->badgeClasses() }}">{{ $ticket->status->label() }}</span>
        <span class="badge {{ $ticket->priority->badgeClasses() }}">{{ $ticket->priority->short() }}</span>
        @if($ticket->isOverdue())<span class="badge bg-red-100 text-red-800">Overdue since {{ $ticket->due_on->format('j M') }}</span>@endif
        @if($ticket->auto_closed)<span class="badge bg-gray-100 text-gray-600">Closed without confirmation</span>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">From</dt><dd>{{ $ticket->requester->name }}<div class="text-xs text-gray-500">{{ $ticket->requester->designation }}{{ $ticket->requester->phone ? ' · '.$ticket->requester->phone : '' }}</div></dd></div>
                    <div><dt class="text-gray-500">Where</dt><dd>{{ $ticket->unitName() }}</dd></div>
                    <div><dt class="text-gray-500">About</dt><dd>{{ $ticket->category->label() }}</dd></div>
                    <div><dt class="text-gray-500">Raised</dt><dd>{{ $ticket->created_at->format('j M Y, H:i') }}@unless($ticket->creator->is($ticket->requester))<div class="text-xs text-gray-500">logged by {{ $ticket->creator->name }}</div>@endunless</dd></div>
                    @if($ticket->asset)<div class="sm:col-span-2"><dt class="text-gray-500">Equipment</dt><dd><a href="{{ route('ict.assets.show', $ticket->asset) }}" class="text-brand-700 hover:underline">{{ $ticket->asset->label() }}</a>@if($ticket->asset->serial_number)<span class="text-xs text-gray-500"> · S/N {{ $ticket->asset->serial_number }}</span>@endif</dd></div>@endif
                    <div class="sm:col-span-2"><dt class="text-gray-500">Details</dt><dd class="whitespace-pre-line">{{ $ticket->details }}</dd></div>
                    @if($ticket->resolution)<div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Fix · {{ $ticket->resolver?->name }}, {{ $ticket->resolved_at?->format('j M Y') }}{{ $ticket->resolvedOnTime() === false ? ' (after the due date)' : '' }}</dt><dd class="whitespace-pre-line">{{ $ticket->resolution }}</dd></div>@endif
                    @if($ticket->closed_at && ! $ticket->auto_closed)<div class="sm:col-span-2"><dt class="text-gray-500">Confirmed {{ $ticket->closed_at->format('j M Y') }}</dt><dd>{{ $ticket->rating ? 'Rating: '.$ticket->rating.'/5' : 'Not rated' }}@if($ticket->feedback)<div class="whitespace-pre-line">{{ $ticket->feedback }}</div>@endif</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Trail</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @forelse($comments as $c)
                        <li @class(['flex gap-3 px-4 py-2.5', 'bg-gold-50' => $c->internal])><span class="w-32 shrink-0 text-gray-500">{{ $c->created_at->format('j M Y, H:i') }}</span>
                            <div class="min-w-0"><span @class(['badge mr-1', 'bg-gold-100 text-gold-900' => $c->internal, 'bg-gray-100 text-gray-700' => ! $c->internal])>{{ $c->kindLabel() }}</span><span class="whitespace-pre-line">{{ $c->body }}</span>
                                <div class="text-xs text-gray-500">{{ $c->user->name }}</div></div></li>
                    @empty
                        <li class="px-4 py-3 text-gray-500">Nothing yet. The ICT team has been told.</li>
                    @endforelse
                </ol>
                @if(($officer || $isRequester) && $ticket->status->isOpen())
                    <form method="POST" action="{{ route('ict.tickets.comment', $ticket) }}" class="space-y-2 border-t border-gray-100 p-4 text-sm">@csrf
                        <label for="body" class="form-label">{{ $officer ? 'Add to the trail' : 'Add information or reply' }}</label>
                        <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                        @error('body')<p class="form-error">{{ $message }}</p>@enderror
                        @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                        <div class="flex flex-wrap items-center gap-2">
                            <button class="btn-secondary btn-sm">{{ $officer && ! $isRequester ? 'Reply to '.$ticket->requester->name : 'Send' }}</button>
                            @if($officer)
                                <button name="internal" value="1" class="btn-secondary btn-sm">Note for ICT only</button>
                                <button name="hold" value="1" class="btn-secondary btn-sm">Put on hold (say why)</button>
                            @endif
                        </div>
                    </form>
                @endif
            </section>

            @if($others->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Other requests about this equipment</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($others as $o)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><span><a href="{{ route('ict.tickets.show', $o) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $o->number }}</a> {{ $o->subject }}</span>
                                <span class="badge {{ $o->status->badgeClasses() }}">{{ $o->status->label() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">With</dt><dd class="text-right">{{ $ticket->technician?->name ?? 'Not yet assigned' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Due</dt><dd @class(['font-medium text-red-700' => $ticket->isOverdue()])>{{ $ticket->due_on->format('j M Y') }}</dd></div>
                </dl>
            </section>

            @if($ticket->status->isOpen() && $officer)
                @if(! $ticket->assigned_to && ! $manager)
                    <form method="POST" action="{{ route('ict.tickets.assign', $ticket) }}" class="card card-body text-sm">@csrf
                        <input type="hidden" name="assigned_to" value="{{ auth()->id() }}">
                        <button class="btn-primary btn-sm">Take this request</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('ict.tickets.resolve', $ticket) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Resolve</p>
                    <label for="resolution" class="form-label">What was wrong and what was done</label>
                    <textarea id="resolution" name="resolution" rows="3" required maxlength="5000" class="form-input">{{ old('resolution') }}</textarea>
                    @error('resolution')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Mark resolved</button>
                </form>
                @if($manager)
                    <form method="POST" action="{{ route('ict.tickets.assign', $ticket) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">{{ $ticket->assigned_to ? 'Reassign' : 'Assign' }}</p>
                        <label for="assigned_to" class="form-label">Technician</label>
                        <select id="assigned_to" name="assigned_to" required class="form-input"><option value="">Choose…</option>
                            @foreach($team as $p)@continue($p->id === $ticket->assigned_to)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                        @error('assigned_to')<p class="form-error">{{ $message }}</p>@enderror
                        <label for="note" class="form-label">Note (optional)</label>
                        <input id="note" name="note" maxlength="2000" class="form-input">
                        <button class="btn-secondary btn-sm">Assign</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('ict.tickets.priority', $ticket) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Priority</p>
                    <select name="priority" aria-label="Priority" class="form-input">@foreach($priorities as $v => $l)<option value="{{ $v }}" @selected($ticket->priority->value === $v)>{{ $l }}</option>@endforeach</select>
                    @error('priority')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="reason" required maxlength="1000" placeholder="Why" aria-label="Why the priority changes" class="form-input">
                    <button class="btn-secondary btn-sm">Change priority</button>
                </form>
            @elseif($ticket->status->isOpen())
                <section class="card card-body text-sm text-gray-600">The ICT team is working on it. You will be told when it is fixed.</section>
            @endif

            @if($canConfirm)
                <form method="POST" action="{{ route('ict.tickets.close', $ticket) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Is it fixed?</p>
                    <label for="rating" class="form-label">Rate the help you got</label>
                    <select id="rating" name="rating" class="form-input"><option value="">No rating</option>
                        @foreach([5 => '5 — excellent', 4 => '4 — good', 3 => '3 — fair', 2 => '2 — poor', 1 => '1 — very poor'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                    <label for="feedback" class="form-label">Comments (optional)</label>
                    <textarea id="feedback" name="feedback" rows="2" maxlength="2000" class="form-input"></textarea>
                    @error('rating')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Yes, it is fixed</button>
                </form>
            @endif
            @if(! $ticket->status->isOpen() && ($isRequester || $officer))
                <form method="POST" action="{{ route('ict.tickets.reopen', $ticket) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $isRequester ? 'Still not fixed?' : 'Reopen' }}</p>
                    <label for="reason" class="form-label">What is still wrong</label>
                    <textarea id="reason" name="reason" rows="2" required maxlength="2000" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Reopen the request</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
