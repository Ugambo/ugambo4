<x-app-layout :title="$dr->number">
    <x-slot name="header">{{ $dr->subject }}</x-slot>
    @include('planning.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $dr->number }}</span>
        <span class="badge {{ $dr->status->badgeClasses() }}">{{ $dr->status->label() }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $dr->isExternal() ? 'From outside the Service' : 'Internal' }}</span>
        @if($dr->isLate())<span class="badge bg-red-100 text-red-800">Was needed by {{ $dr->needed_by->format('j M') }}</span>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">From</dt><dd>{{ $dr->from() }}@if($dr->contact)<div class="text-xs text-gray-500">{{ $dr->contact }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Needed by</dt><dd>{{ $dr->needed_by?->format('l j M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Received</dt><dd>{{ $dr->created_at->format('j M Y, H:i') }}<div class="text-xs text-gray-500">logged by {{ $dr->logger?->name }}</div></dd></div>
                    <div><dt class="text-gray-500">Prepared by</dt><dd>{{ $dr->assignee?->name ?? 'Not yet assigned' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Details</dt><dd class="whitespace-pre-line">{{ $dr->details }}</dd></div>
                    @if($dr->purpose)<div class="sm:col-span-2"><dt class="text-gray-500">What it is for</dt><dd>{{ $dr->purpose }}</dd></div>@endif
                    @if($dr->approver)<div><dt class="text-gray-500">Release approved by</dt><dd>{{ $dr->approver->name }}{{ $dr->approved_at ? ', '.$dr->approved_at->format('j M Y') : ' (waiting)' }}</dd></div>@endif
                    @if($dr->response)<div class="sm:col-span-2"><dt class="text-gray-500">{{ $dr->status->value === 'declined' ? 'Declined' : 'Answer' }}</dt><dd class="whitespace-pre-line">{{ $dr->response }}</dd></div>@endif
                </dl>
            </section>

            @if($dr->attachments->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Papers</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($dr->attachments as $p)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('planning.requests.attachment', [$dr, $p]) }}" class="text-brand-700 hover:underline">{{ $p->original_name }}</a>
                                <span class="text-xs text-gray-500">{{ ['request' => 'With the request', 'data' => 'The data', 'comment' => 'With a message'][$p->category] ?? '' }} · {{ $p->created_at->format('j M Y') }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @include('procurement.partials.trail', ['events' => $dr->events])

            @if($dr->isOpen())
                <form method="POST" action="{{ route('planning.requests.comment', $dr) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <label for="body" class="form-label">Write a message on the request</label>
                    <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <div><button class="btn-secondary btn-sm">Send</button></div>
                </form>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($canApprove)
                <form method="POST" action="{{ route('planning.requests.decide', $dr) }}" class="card card-body space-y-2 text-sm" x-data="{ d: 'approve' }">@csrf
                    <p class="font-semibold">Release the data to {{ $dr->organisation }}?</p>
                    <p class="text-xs text-gray-500">The data prepared is under Papers.</p>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="approve" x-model="d"> Approve the release</label>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="refuse" x-model="d"> Do not release</label>
                    <textarea name="note" rows="2" maxlength="2000" :required="d === 'refuse'" aria-label="Note" placeholder="Note (needed if not released)" class="form-input"></textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Send</button>
                </form>
            @endif

            @if($officer && $dr->isOpen())
                <form method="POST" action="{{ route('planning.requests.assign', $dr) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $dr->assigned_to ? 'Hand to another officer' : 'Take up' }}</p>
                    <select name="assigned_to" aria-label="Officer" class="form-input">
                        @foreach($officers as $o)<option value="{{ $o->id }}" @selected(($dr->assigned_to ?? auth()->id()) === $o->id)>{{ $o->name }}</option>@endforeach
                    </select>
                    @error('assigned_to')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">{{ $dr->assigned_to ? 'Hand over' : 'Take up' }}</button>
                </form>

                @if($dr->isExternal() && in_array($dr->status->value, ['new', 'in_progress'], true))
                    <form method="POST" action="{{ route('planning.requests.submit', $dr) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Send for approval to release</p>
                        <input name="attachments[]" type="file" multiple aria-label="The data prepared" class="block w-full text-sm">
                        <textarea name="note" rows="2" maxlength="2000" aria-label="Note" placeholder="Note to the approver (optional)" class="form-input"></textarea>
                        @error('request')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-primary btn-sm">Send for approval</button>
                        <p class="text-xs text-gray-500">Data goes outside the Service only once approved.</p>
                    </form>
                @endif

                @if(! $dr->isExternal() || $dr->status->value === 'approved')
                    <form method="POST" action="{{ route('planning.requests.close', $dr) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm" x-data="{ o: 'sent' }">@csrf
                        <p class="font-semibold">Close</p>
                        <label class="flex items-center gap-2"><input type="radio" name="outcome" value="sent" x-model="o"> Data sent</label>
                        <label class="flex items-center gap-2"><input type="radio" name="outcome" value="declined" x-model="o"> Decline</label>
                        <textarea name="response" rows="3" required maxlength="5000" aria-label="Answer" placeholder="What was sent, or why it is declined" class="form-input">{{ old('response') }}</textarea>
                        @error('response')<p class="form-error">{{ $message }}</p>@enderror
                        <input x-show="o === 'sent'" name="attachments[]" type="file" multiple aria-label="The data" class="block w-full text-sm">
                        <button class="btn-primary btn-sm">Close the request</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('planning.requests.close', $dr) }}" class="card card-body space-y-2 text-sm">@csrf
                        <input type="hidden" name="outcome" value="declined">
                        <p class="font-semibold">Decline</p>
                        <textarea name="response" rows="2" required maxlength="5000" aria-label="Reason" placeholder="Why it is declined" class="form-input"></textarea>
                        <button class="btn-secondary btn-sm">Decline</button>
                    </form>
                @endif
            @elseif($dr->isOpen())
                <section class="card card-body text-sm text-gray-600">{{ $dr->assigned_to ? $dr->assignee?->name.' of Planning, Research & Statistics is preparing this.' : 'Waiting for Planning, Research & Statistics to take it up.' }}</section>
            @endif
        </aside>
    </div>
</x-app-layout>
