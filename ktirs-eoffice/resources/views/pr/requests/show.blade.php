<x-app-layout :title="$pr->number">
    <x-slot name="header">{{ $pr->subject }}</x-slot>
    @include('pr.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $pr->number }}</span>
        <span class="badge {{ $pr->status->badgeClasses() }}">{{ $pr->status->label() }}</span>
        @if($pr->isOpen() && $pr->needed_by?->lt(today()))<span class="badge bg-red-100 text-red-800">Was needed by {{ $pr->needed_by->format('j M') }}</span>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Asked for</dt><dd>{{ $pr->kind->label() }}</dd></div>
                    <div><dt class="text-gray-500">Needed by</dt><dd>{{ $pr->needed_by?->format('l j M Y') ?? 'No date given' }}</dd></div>
                    <div><dt class="text-gray-500">Asked by</dt><dd>{{ $pr->requester?->name }}<div class="text-xs text-gray-500">{{ $pr->directorate?->name }} · {{ $pr->created_at->format('j M Y, H:i') }}</div></dd></div>
                    <div><dt class="text-gray-500">Handled by</dt><dd>{{ $pr->handler?->name ?? 'Not yet taken up' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Details</dt><dd class="whitespace-pre-line">{{ $pr->details }}</dd></div>
                    @if($pr->pressRelease)<div><dt class="text-gray-500">Press release</dt><dd><a href="{{ route('pr.releases.show', $pr->pressRelease) }}" class="text-brand-700 hover:underline">{{ $pr->pressRelease->number }}</a> ({{ mb_strtolower($pr->pressRelease->status->label()) }})</dd></div>@endif
                    @if($pr->campaign)<div><dt class="text-gray-500">Campaign</dt><dd>{{ $pr->campaign->number }}: {{ $pr->campaign->title }}</dd></div>@endif
                    @if($pr->response)<div class="sm:col-span-2"><dt class="text-gray-500">Public Relations</dt><dd class="whitespace-pre-line">{{ $pr->response }}</dd></div>@endif
                </dl>
            </section>

            @include('partials.unit-papers', ['attachments' => $pr->attachments, 'route' => 'pr.requests.attachment', 'owner' => $pr])
            @include('procurement.partials.trail', ['events' => $pr->events])

            @if($pr->isOpen())
                <form method="POST" action="{{ route('pr.requests.comment', $pr) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <label for="body" class="form-label">Write a message on the request</label>
                    <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <div><button class="btn-secondary btn-sm">Send</button></div>
                </form>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($officer && $pr->isOpen())
                <form method="POST" action="{{ route('pr.requests.take-up', $pr) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $pr->handled_by ? 'Hand to another officer' : 'Take up' }}</p>
                    <select name="handled_by" aria-label="Officer" class="form-input">
                        @foreach($officers as $o)<option value="{{ $o->id }}" @selected(($pr->handled_by ?? auth()->id()) === $o->id)>{{ $o->name }}</option>@endforeach
                    </select>
                    @error('handled_by')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">{{ $pr->handled_by ? 'Hand over' : 'Take up' }}</button>
                </form>
                <section class="card card-body space-y-2 text-sm">
                    <p class="font-semibold">Answer it with</p>
                    @unless($pr->press_release_id)<a href="{{ route('pr.releases.create', ['request' => $pr->id]) }}" class="btn-secondary btn-sm">A press release</a>@endunless
                    @unless($pr->campaign_id)<a href="{{ route('pr.campaigns.create', ['request' => $pr->id]) }}" class="btn-secondary btn-sm">A campaign</a>@endunless
                    <p class="text-xs text-gray-500">The request is marked done when the release is issued or the campaign completed.</p>
                </section>
                <form method="POST" action="{{ route('pr.requests.close', $pr) }}" class="card card-body space-y-2 text-sm" x-data="{ o: 'done' }">@csrf
                    <p class="font-semibold">Close</p>
                    <label class="flex items-center gap-2"><input type="radio" name="outcome" value="done" x-model="o"> Done</label>
                    <label class="flex items-center gap-2"><input type="radio" name="outcome" value="declined" x-model="o"> Decline</label>
                    <textarea name="response" rows="3" maxlength="5000" :required="o === 'declined'" aria-label="Note to the requester" placeholder="Note to the requester (needed to decline)" class="form-input">{{ old('response') }}</textarea>
                    @error('response')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Close the request</button>
                </form>
            @elseif($pr->isOpen())
                <section class="card card-body text-sm text-gray-600">{{ $pr->handled_by ? $pr->handler?->name.' of Public Relations is handling this.' : 'Waiting for Public Relations to take it up.' }}</section>
            @endif
        </aside>
    </div>
</x-app-layout>
