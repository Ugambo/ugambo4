<x-app-layout :title="$asset->tag">
    <x-slot name="header">{{ trim($asset->make.' '.$asset->model) }}</x-slot>
    @include('ict.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $asset->tag }}</span>
        <span class="badge {{ $asset->status->badgeClasses() }}">{{ $asset->status->label() }}</span>
        @if($asset->underWarranty())<span class="badge bg-brand-100 text-brand-800">Under warranty</span>@endif
        <span class="ml-auto flex flex-wrap gap-2">
            @if($asset->assigned_to && $asset->status->isActive() && ($officer || $asset->assigned_to === auth()->id()))
                <a href="{{ route('ict.assets.handover', $asset) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Handover form</a>
            @endif
            @if($asset->assigned_to === auth()->id() && $asset->status->isActive())
                <a href="{{ route('ict.tickets.create', ['asset' => $asset->id]) }}" class="btn-secondary btn-sm">Report a fault</a>
            @endif
            @if($officer)<a href="{{ route('ict.assets.edit', $asset) }}" class="btn-secondary btn-sm"><x-icon name="pencil" class="h-4 w-4" /> Edit details</a>@endif
        </span>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Kind</dt><dd>{{ $asset->category->label() }}</dd></div>
                    <div><dt class="text-gray-500">Serial number</dt><dd>{{ $asset->serial_number ?? '—' }}</dd></div>
                    @if($asset->description)<div class="sm:col-span-2"><dt class="text-gray-500">Description</dt><dd>{{ $asset->description }}</dd></div>@endif
                    <div><dt class="text-gray-500">With</dt><dd>{{ $asset->holder?->name ?? '—' }}@if($asset->holder && ! $asset->holder->is_active) <span class="text-xs font-medium text-red-700">(has left)</span>@endif</dd></div>
                    <div><dt class="text-gray-500">Where</dt><dd>{{ $asset->whereabouts() }}</dd></div>
                    <div><dt class="text-gray-500">Acquired</dt><dd>{{ $asset->acquired_on?->format('j M Y') ?? '—' }}@if($asset->age() !== null) <span class="text-xs text-gray-500">({{ number_format($asset->age(), 1) }} years)</span>@endif</dd></div>
                    <div><dt class="text-gray-500">Warranty until</dt><dd>{{ $asset->warranty_until?->format('j M Y') ?? '—' }}</dd></div>
                    @if($register)
                        <div><dt class="text-gray-500">Cost</dt><dd>{{ $asset->cost !== null ? '₦'.number_format((float) $asset->cost, 2) : '—' }}</dd></div>
                        <div><dt class="text-gray-500">Supplier · reference</dt><dd>{{ $asset->supplier ?? '—' }}{{ $asset->purchase_ref ? ' · '.$asset->purchase_ref : '' }}</dd></div>
                        @if($asset->notes)<div class="sm:col-span-2"><dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $asset->notes }}</dd></div>@endif
                    @endif
                    @if($asset->disposed_on)<div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Disposed of {{ $asset->disposed_on->format('j M Y') }} · {{ $asset->disposal_method?->label() }} · {{ $asset->disposer?->name }}</dt><dd class="whitespace-pre-line">{{ $asset->disposal_note }}</dd></div>@endif
                    @if($asset->disposal_requested_at)
                        <div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Disposal proposed {{ $asset->disposal_requested_at->format('j M Y') }} by {{ $asset->disposalRequester?->name ?? '—' }} · {{ $asset->disposal_proposed_method?->label() }}</dt>
                            <dd class="whitespace-pre-line">{{ $asset->disposal_reason }}</dd>
                            <dd class="mt-1 text-xs {{ $asset->disposal_approved_at ? 'text-green-800' : 'text-gold-900' }}">
                                @if($asset->disposal_approved_at)Approved {{ $asset->disposal_approved_at->format('j M Y') }} by {{ $asset->disposalApprover?->name }}{{ $asset->disposal_approval_note ? ': '.$asset->disposal_approval_note : '' }}
                                @else Waiting for approval by {{ $disposalApprover?->name ?? 'the Executive Chairman' }}@endif</dd></div>
                    @endif
                </dl>
            </section>

            @if($approver && $asset->awaitsDisposalApproval())
                <form method="POST" action="{{ route('ict.assets.disposal.decide', $asset) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Approve disposing of {{ $asset->tag }}?</p>
                    <p class="text-gray-600">{{ $asset->disposalRequester?->name }} proposes {{ mb_strtolower($asset->disposal_proposed_method?->label() ?? '') }}: {{ $asset->disposal_reason }}</p>
                    <textarea name="note" rows="2" maxlength="2000" placeholder="Note (needed if you keep it on the register)" aria-label="Note" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror @error('decision')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap gap-2"><button name="decision" value="approve" class="btn-primary btn-sm">Approve the disposal</button>
                        <button name="decision" value="refuse" class="btn-secondary btn-sm">Keep it on the register</button></div>
                </form>
            @endif

            @include('assets.partials.maintenance', ['asset' => $asset])

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">History</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($asset->movements->reverse() as $m)
                        <li class="flex gap-3 px-4 py-2.5"><span class="w-32 shrink-0 text-gray-500">{{ $m->created_at->format('j M Y, H:i') }}</span>
                            <div class="min-w-0"><span class="font-medium">{{ $m->actionLabel() }}</span>
                                @if($m->action === 'assigned' && $m->toUser) to {{ $m->toUser->name }}@if($m->fromUser) (from {{ $m->fromUser->name }})@endif @endif
                                @if($m->action === 'returned' && $m->fromUser) from {{ $m->fromUser->name }}@endif
                                @if(in_array($m->action, ['assigned', 'moved'], true) && $m->place())<span class="text-gray-600"> · {{ $m->place() }}</span>@endif
                                @if($m->note)<div class="whitespace-pre-line text-gray-700">{{ $m->note }}</div>@endif
                                <div class="text-xs text-gray-500">{{ $m->user->name }}</div></div></li>
                    @endforeach
                </ol>
            </section>

            @if($tickets->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Help desk requests</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($tickets as $t)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><span><a href="{{ route('ict.tickets.show', $t) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $t->number }}</a> {{ $t->subject }} <span class="text-xs text-gray-500">· {{ $t->requester->name }}, {{ $t->created_at->format('j M Y') }}</span></span>
                                <span class="badge {{ $t->status->badgeClasses() }}">{{ $t->status->label() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        @if($officer && $asset->status->isActive())
            @php $s = $asset->status->value; @endphp
            <aside class="order-first min-w-0 space-y-4 lg:order-none">
                @if(in_array($s, ['in_store', 'assigned'], true))
                    <form method="POST" action="{{ route('ict.assets.assign', $asset) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">{{ $asset->assigned_to ? 'Issue to someone else' : 'Issue to a member of staff' }}</p>
                        <select name="assigned_to" required aria-label="Member of staff" class="form-input"><option value="">Choose…</option>
                            @foreach($people as $p)@continue($p->id === $asset->assigned_to)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->staff_id }})</option>@endforeach</select>
                        @error('assigned_to')<p class="form-error">{{ $message }}</p>@enderror
                        <select name="department_id" aria-label="Unit" class="form-input"><option value="">Their own unit</option>
                            @foreach($units as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->directorate?->abbreviation }})</option>@endforeach</select>
                        <input name="location" maxlength="255" placeholder="Room or office (optional)" aria-label="Room or office" class="form-input">
                        <input name="note" maxlength="1000" placeholder="Note (optional)" aria-label="Note" class="form-input">
                        <button class="btn-primary btn-sm">Issue</button>
                    </form>
                @endif

                <form method="POST" action="{{ route('ict.assets.move', $asset) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Move</p>
                    <p class="text-xs text-gray-500">To another office or room, keeping who holds it (a shared printer, a router).</p>
                    <select name="department_id" aria-label="Unit" class="form-input"><option value="">Unit…</option>
                        @foreach($units as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->directorate?->abbreviation }})</option>@endforeach</select>
                    <select name="directorate_id" aria-label="Department" class="form-input"><option value="">or department…</option>
                        @foreach($directorates as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
                    @error('directorate_id')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="location" maxlength="255" placeholder="Room or office" aria-label="Room or office" class="form-input">
                    <button class="btn-secondary btn-sm">Move</button>
                </form>

                <form method="POST" action="{{ route('ict.assets.action', $asset) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Condition</p>
                    <textarea name="note" rows="2" maxlength="1000" placeholder="What is wrong, where it went, or what was done" aria-label="Note" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap gap-2">
                        @if(in_array($s, ['assigned', 'faulty'], true))<button name="action" value="return" class="btn-secondary btn-sm">Back to the store</button>@endif
                        @if($s !== 'under_repair')<button name="action" value="repair" class="btn-secondary btn-sm">Send for repair</button>@endif
                        @if($s === 'under_repair')<button name="action" value="repaired" class="btn-secondary btn-sm">Back from repair</button>@endif
                        @if($s !== 'faulty')<button name="action" value="faulty" class="btn-secondary btn-sm">Mark faulty</button>@endif
                    </div>
                </form>

                @if($manager && in_array($s, ['in_store', 'faulty', 'under_repair'], true))
                    @if($asset->disposalApproved())
                        <form method="POST" action="{{ route('ict.assets.dispose', $asset) }}" class="card card-body space-y-2 text-sm" data-confirm="Record {{ $asset->tag }} as disposed of? It stays in the records but leaves the register.">@csrf
                            <p class="font-semibold">Record the disposal</p>
                            <p class="text-xs text-gray-500">Approved by {{ $asset->disposalApprover?->name }}. Record it once it has been done.</p>
                            <select name="method" aria-label="How" class="form-input">@foreach($methods as $v => $l)<option value="{{ $v }}" @selected(old('method', $asset->disposal_proposed_method?->value) === $v)>{{ $l }}</option>@endforeach</select>
                            @error('method')<p class="form-error">{{ $message }}</p>@enderror
                            <input name="disposed_on" type="date" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" aria-label="Date" class="form-input">
                            @error('disposed_on')<p class="form-error">{{ $message }}</p>@enderror
                            <textarea name="disposal_note" rows="2" required maxlength="2000" placeholder="Buyer and proceeds, or the certificate of destruction" aria-label="How it went" class="form-input"></textarea>
                            @error('disposal_note')<p class="form-error">{{ $message }}</p>@enderror
                            <button class="btn-secondary btn-sm">Record the disposal</button>
                        </form>
                    @elseif(! $asset->awaitsDisposalApproval())
                        <form method="POST" action="{{ route('ict.assets.disposal.propose', $asset) }}" class="card card-body space-y-2 text-sm">@csrf
                            <p class="font-semibold">Propose disposing of it</p>
                            <p class="text-xs text-gray-500">{{ $disposalApprover?->name ?? 'The Executive Chairman' }} approves it first.</p>
                            <select name="proposed_method" aria-label="How" class="form-input">@foreach($methods as $v => $l)<option value="{{ $v }}" @selected(old('proposed_method') === $v)>{{ $l }}</option>@endforeach</select>
                            @error('proposed_method')<p class="form-error">{{ $message }}</p>@enderror
                            <textarea name="reason" rows="2" required maxlength="2000" placeholder="Why: beyond economic repair, obsolete, stolen…" aria-label="Reason" class="form-input">{{ old('reason') }}</textarea>
                            @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                            <button class="btn-secondary btn-sm">Propose disposal</button>
                        </form>
                    @endif
                @endif
            </aside>
        @endif
    </div>
</x-app-layout>
