@if($attachments->isNotEmpty())
    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Papers</h2></div>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach($attachments as $p)
                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route($route, [$owner, $p]) }}" class="text-brand-700 hover:underline">{{ $p->original_name }}</a>
                    <span class="text-xs text-gray-500">{{ ['query' => 'With the query', 'reply' => 'With the reply', 'report' => 'Audit report', 'evidence' => 'Evidence', 'finding' => 'With the finding', 'comment' => 'With a message'][$p->category] ?? '' }} · {{ $p->created_at->format('j M Y') }}</span></li>
            @endforeach
        </ul>
    </section>
@endif
