<x-app-layout :title="$story->headline">
    <x-slot name="header">{{ $story->headline }}</x-slot>
    @include('pr.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $story->tone->badgeClasses() }}">{{ $story->tone->label() }}</span>
        @if($story->response_status === 'needed')<span class="badge bg-red-100 text-red-800">Response needed</span>@elseif($story->response_status === 'done')<span class="badge bg-brand-100 text-brand-800">Response made</span>@endif
        @if($officer)<a href="{{ route('pr.coverage.edit', $story) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Outlet</dt><dd>{{ $story->outlet }} ({{ $story->medium->label() }})</dd></div>
                    <div><dt class="text-gray-500">Published</dt><dd>{{ $story->published_on->format('l j M Y') }}</dd></div>
                    @if($story->url)<div class="sm:col-span-2"><dt class="text-gray-500">Link</dt><dd class="break-all"><a href="{{ $story->url }}" rel="noopener noreferrer nofollow" target="_blank" class="text-brand-700 hover:underline">{{ $story->url }}</a></dd></div>@endif
                    @if($story->summary)<div class="sm:col-span-2"><dt class="text-gray-500">What it says</dt><dd class="whitespace-pre-line">{{ $story->summary }}</dd></div>@endif
                    @if($story->pressRelease)<div><dt class="text-gray-500">Following</dt><dd><a href="{{ route('pr.releases.show', $story->pressRelease) }}" class="text-brand-700 hover:underline">{{ $story->pressRelease->number }}</a> {{ $story->pressRelease->title }}</dd></div>@endif
                    @if($story->campaign)<div><dt class="text-gray-500">Campaign</dt><dd>{{ $story->campaign->number }}: {{ $story->campaign->title }}</dd></div>@endif
                    @if($story->response_note)<div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Response · {{ $story->responder?->name }}, {{ $story->responded_at?->format('j M Y') }}</dt><dd class="whitespace-pre-line">{{ $story->response_note }}</dd></div>@endif
                </dl>
            </section>
            @include('partials.unit-papers', ['attachments' => $story->attachments, 'route' => 'pr.coverage.attachment', 'owner' => $story])
            @include('procurement.partials.trail', ['events' => $story->events])
            <form method="POST" action="{{ route('pr.coverage.comment', $story) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                <label for="cbody" class="form-label">Write a message on the story</label>
                <textarea id="cbody" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                @error('body')<p class="form-error">{{ $message }}</p>@enderror
                <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                <div><button class="btn-secondary btn-sm">Send</button></div>
            </form>
        </div>
        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm"><p class="text-gray-500">Recorded by</p><p>{{ $story->recorder?->name }}, {{ $story->created_at->format('j M Y') }}</p></section>
            @if($officer && $story->needsResponse())
                <form method="POST" action="{{ route('pr.coverage.respond', $story) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Record the response</p>
                    <textarea name="response_note" rows="4" required maxlength="5000" aria-label="Response" placeholder="e.g. Rejoinder sent to the editor on 16 Jan; published 18 Jan" class="form-input">{{ old('response_note') }}</textarea>
                    @error('response_note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
