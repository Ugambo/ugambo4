<x-app-layout title="Circulars">
    <x-slot name="header">Circulars</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <nav class="flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Circular lists">
            @foreach(array_filter(['mine' => 'For me', 'issued' => $canIssue ? 'Issued and drafts' : null, 'all' => $canSeeAll ? 'All circulars' : null]) as $v => $l)
                <a href="{{ route('circulars.index', ['view' => $v]) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $view === $v, 'text-gray-600 hover:text-gray-900' => $view !== $v])
                   @if($view === $v) aria-current="page" @endif>{{ $l }}@if($v === 'mine' && $waiting) <span class="ml-1 rounded-full bg-gold-500 px-1.5 text-xs text-white">{{ $waiting }}</span>@endif</a>
            @endforeach
        </nav>
        <div class="flex flex-wrap gap-2">
            <form method="GET" class="flex gap-2">
                <input type="hidden" name="view" value="{{ $view }}">
                <input name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Search subject or reference" aria-label="Search circulars">
            </form>
            @if($canIssue)<a href="{{ route('circulars.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New circular</a>@endif
        </div>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Circular</th><th class="hidden md:table-cell">Issued by</th><th class="hidden sm:table-cell">To</th><th>@if($view === 'mine') Your copy @else Status @endif</th></tr></thead>
            <tbody>
            @forelse($circulars as $c)
                @php $read = $view === 'mine' ? $c->reads->first() : null; $unread = $read && ! $read->read_at; @endphp
                <tr @class(['bg-gold-50/50' => $unread])>
                    <td>
                        <a href="{{ route('circulars.show', $c) }}" @class(['text-brand-800 hover:underline', 'font-semibold' => $unread])>{{ $c->title }}</a>
                        <div class="text-xs text-gray-500"><span class="font-mono">{{ $c->reference ?? 'Draft' }}</span>@if($c->published_at) · {{ $c->published_at->format('j M Y') }}@endif</div>
                    </td>
                    <td class="hidden text-sm md:table-cell">{{ $c->issuer->name }}</td>
                    <td class="hidden text-sm sm:table-cell">{{ $c->audienceLabel() }}</td>
                    <td class="text-sm">
                        @if($c->isWithdrawn())
                            <span class="badge bg-red-100 text-red-800">Withdrawn</span>
                        @elseif($view === 'mine')
                            @if($unread)<span class="badge bg-gold-100 text-gold-900">New</span>
                            @elseif($c->requires_ack && ! $read?->acknowledged_at)<span class="badge bg-gold-100 text-gold-900">Please acknowledge</span>
                            @elseif($c->requires_ack)<span class="badge bg-brand-100 text-brand-800">Acknowledged</span>
                            @else<span class="text-gray-500">Read</span>@endif
                        @else
                            <span class="badge {{ $c->status->badgeClasses() }}">{{ $c->status->label() }}</span>
                            @if($c->isPublished())<span class="text-xs text-gray-500">{{ $c->recipients_count }} people</span>@endif
                        @endif
                        @if($c->isPublished() && $c->isExpired())<span class="text-xs text-gray-500">· expired</span>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-8 text-center text-gray-500">No circulars here yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $circulars->links() }}</div>
</x-app-layout>
