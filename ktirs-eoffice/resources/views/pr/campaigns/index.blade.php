<x-app-layout title="Publicity campaigns">
    <x-slot name="header">Publicity campaigns</x-slot>
    @include('pr.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number or title" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="current" @selected($filters['status'] === 'current')>Planned and running</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All</option></select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-3">
            <button class="btn-secondary">Show</button>
            @if($officer)<a href="{{ route('pr.campaigns.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Plan a campaign</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Campaign</th><th>Title</th><th>Runs</th><th>Channels</th><th class="text-right">Budget (₦)</th><th class="text-right">Calendar</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($campaigns as $c)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('pr.campaigns.show', $c) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $c->number }}</a></td>
                    <td class="min-w-56">{{ $c->title }}</td>
                    <td class="whitespace-nowrap">{{ $c->starts_on->format('j M') }} – {{ $c->ends_on->format('j M Y') }}</td>
                    <td class="min-w-40 text-xs">{{ implode(', ', $c->channelLabels()) }}</td>
                    <td class="text-right">{{ $c->budget !== null ? number_format((float) $c->budget, 2) : '—' }}</td>
                    <td class="text-right">{{ $c->items_count }}</td>
                    <td><span class="badge {{ $c->status->badgeClasses() }}">{{ $c->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No campaigns here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $campaigns->links() }}</div>
    </section>
</x-app-layout>
