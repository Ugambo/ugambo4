<x-app-layout :title="$campaign->number">
    <x-slot name="header">{{ $campaign->title }}</x-slot>
    @include('pr.nav')
    @php $status = $campaign->status->value; @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $campaign->number }}</span>
        <span class="badge {{ $campaign->status->badgeClasses() }}">{{ $campaign->status->label() }}</span>
        @if($status === 'approved' && $campaign->ends_on->lt(today()))<span class="badge bg-red-100 text-red-800">Ended {{ $campaign->ends_on->format('j M') }}: report due</span>@endif
        <div class="ml-auto flex flex-wrap gap-2">
            @if($officer && $campaign->isEditable())<a href="{{ route('pr.campaigns.edit', $campaign) }}" class="btn-secondary btn-sm"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>@endif
            @if($officer && ! in_array($status, ['completed', 'cancelled'], true))
                <a href="{{ route('pr.calendar.index', ['month' => $campaign->starts_on->format('Y-m'), 'campaign' => $campaign->id]) }}" class="btn-secondary btn-sm"><x-icon name="calendar" class="h-4 w-4" /> Calendar</a>
                <a href="{{ route('pr.releases.create', ['campaign' => $campaign->id]) }}" class="btn-secondary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Press release</a>
            @endif
            @if($officer)<a href="{{ route('pr.coverage.create', ['campaign' => $campaign->id]) }}" class="btn-secondary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Coverage</a>@endif
        </div>
    </div>
    @if($status === 'returned' && $campaign->decision_note)
        <div class="mb-4 rounded-md bg-gold-50 p-3 text-sm text-gold-900"><span class="font-medium">Returned by the Executive Chairman:</span> {{ $campaign->decision_note }}</div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Runs</dt><dd>{{ $campaign->starts_on->format('j M Y') }} to {{ $campaign->ends_on->format('j M Y') }}</dd></div>
                    <div><dt class="text-gray-500">Estimated cost</dt><dd>{{ $campaign->budget !== null ? '₦'.number_format((float) $campaign->budget, 2) : '—' }}</dd></div>
                    <div><dt class="text-gray-500">Channels</dt><dd>{{ implode(', ', $campaign->channelLabels()) }}</dd></div>
                    <div><dt class="text-gray-500">For</dt><dd>{{ $campaign->audience ?: '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Objective and message</dt><dd class="whitespace-pre-line">{{ $campaign->objective }}</dd></div>
                    @if($campaign->report)
                        <div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Report · {{ $campaign->completed_at?->format('j M Y') }}{{ $campaign->reach ? ' · Reach: '.$campaign->reach : '' }}</dt><dd class="whitespace-pre-line">{{ $campaign->report }}</dd></div>
                    @endif
                    @if($status === 'cancelled' && $campaign->decision_note)<div class="sm:col-span-2"><dt class="text-gray-500">Cancelled</dt><dd>{{ $campaign->decision_note }}</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">On the publication calendar</h2></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($campaign->items->sortBy('happens_on') as $i)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                            <span><span class="w-28 font-medium">{{ $i->happens_on->format('D j M') }}{{ $i->time ? ' '.$i->time : '' }}</span> · {{ $i->channel->label() }} · {{ $i->title }}{{ $i->outlet ? ' ('.$i->outlet.')' : '' }}<span class="block text-xs text-gray-500">{{ $i->assignee?->name }}{{ $i->outcome ? ' · '.$i->outcome : '' }}</span></span>
                            <span class="badge {{ $i->badgeClasses() }}">{{ $i->statusLabel() }}</span></li>
                    @empty
                        <li class="px-4 py-3 text-gray-500">Nothing yet.</li>
                    @endforelse
                </ul>
            </section>

            @if($campaign->releases->isNotEmpty() || $campaign->coverage->isNotEmpty() || $requests->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Linked</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($requests as $r)<li class="px-4 py-2">Request <a href="{{ route('pr.requests.show', $r) }}" class="text-brand-700 hover:underline">{{ $r->number }}</a> from {{ $r->requester?->name }}</li>@endforeach
                        @foreach($campaign->releases as $r)<li class="flex justify-between gap-2 px-4 py-2"><span>Press release <a href="{{ route('pr.releases.show', $r) }}" class="text-brand-700 hover:underline">{{ $r->number }}</a> {{ $r->title }}</span><span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span></li>@endforeach
                        @foreach($campaign->coverage as $c)<li class="flex justify-between gap-2 px-4 py-2"><span>Story: <a href="{{ route('pr.coverage.show', $c) }}" class="text-brand-700 hover:underline">{{ $c->headline }}</a> ({{ $c->outlet }})</span><span class="badge {{ $c->tone->badgeClasses() }}">{{ $c->tone->label() }}</span></li>@endforeach
                    </ul>
                </section>
            @endif

            @include('partials.unit-papers', ['attachments' => $campaign->attachments, 'route' => 'pr.campaigns.attachment', 'owner' => $campaign])
            @include('procurement.partials.trail', ['events' => $campaign->events])
            <form method="POST" action="{{ route('pr.campaigns.comment', $campaign) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                <label for="cbody" class="form-label">Write a message on the campaign</label>
                <textarea id="cbody" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                @error('body')<p class="form-error">{{ $message }}</p>@enderror
                <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                <div><button class="btn-secondary btn-sm">Send</button></div>
            </form>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Planned by</dt><dd class="text-right">{{ $campaign->creator?->name }}</dd></div>
                    @if($campaign->submitted_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Sent for approval</dt><dd>{{ $campaign->submitted_at->format('j M Y') }}</dd></div>@endif
                    @if($campaign->decided_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Decided</dt><dd class="text-right">{{ $campaign->decided_at->format('j M Y') }}<div class="text-xs text-gray-500">{{ $campaign->decider?->name }}</div></dd></div>@endif
                </dl>
            </section>

            @if($officer && $campaign->isEditable())
                <form method="POST" action="{{ route('pr.campaigns.submit', $campaign) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Send for approval</p>
                    <p class="text-gray-600">It goes to the Executive Chairman.</p>
                    @error('campaign')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Send for approval</button>
                </form>
            @endif

            @if($isEc && $status === 'submitted')
                <form method="POST" action="{{ route('pr.campaigns.decide', $campaign) }}" class="card card-body space-y-2 text-sm" x-data="{ a: 'approve' }">@csrf
                    <p class="font-semibold">Your approval</p>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="approve" x-model="a"> Approve</label>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="return" x-model="a"> Return for changes</label>
                    <textarea name="note" rows="3" maxlength="5000" :required="a === 'return'" aria-label="Note" placeholder="Note (needed to return it)" class="form-input"></textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror @error('decision')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @elseif($status === 'submitted')
                <section class="card card-body text-sm text-gray-600">Waiting for the Executive Chairman to approve.</section>
            @endif

            @if($officer && $status === 'approved')
                <form method="POST" action="{{ route('pr.campaigns.complete', $campaign) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Report and complete</p>
                    <textarea name="report" rows="6" required maxlength="20000" aria-label="Report" placeholder="What was done, what it cost, what came of it" class="form-input">{{ old('report') }}</textarea>
                    <input name="reach" maxlength="300" value="{{ old('reach') }}" aria-label="Reach" placeholder="Reach (e.g. 6 radio stations, about 1.2 million listeners)" class="form-input">
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    @error('report')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Complete</button>
                </form>
            @endif

            @if($officer && ! in_array($status, ['completed', 'cancelled'], true))
                <form method="POST" action="{{ route('pr.campaigns.cancel', $campaign) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Cancel</p>
                    <textarea name="note" rows="2" required maxlength="5000" aria-label="Why" placeholder="Why it is cancelled" class="form-input"></textarea>
                    <p class="text-xs text-gray-500">Planned calendar items are cancelled with it.</p>
                    <button class="btn-secondary btn-sm">Cancel the campaign</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
