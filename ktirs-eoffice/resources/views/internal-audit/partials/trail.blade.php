{{-- The history of a programme, audit, query or finding. Needs $events. --}}
<section class="card">
    <div class="card-header"><h2 class="font-semibold">Trail</h2></div>
    <ol class="divide-y divide-gray-100 text-sm">
        @forelse($events as $e)
            <li @class(['flex gap-3 px-4 py-2.5', 'bg-gray-50' => $e->kind === 'comment'])><span class="w-32 shrink-0 text-gray-500">{{ $e->created_at->format('j M Y, H:i') }}</span>
                <div class="min-w-0">@if($e->kind === 'comment')<span class="badge mr-1 bg-gray-100 text-gray-700">Message</span>@endif<span class="whitespace-pre-line">{{ $e->body }}</span>
                    <div class="text-xs text-gray-500">{{ $e->user?->name }}</div></div></li>
        @empty
            <li class="px-4 py-3 text-gray-500">Nothing yet.</li>
        @endforelse
    </ol>
</section>
