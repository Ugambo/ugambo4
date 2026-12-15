<x-app-layout title="Requests for data">
    <x-slot name="header">Requests for data</x-slot>
    @include('planning.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, subject or organisation" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="open" @selected($filters['status'] === 'open')>Open</option>
                <option value="mine" @selected($filters['status'] === 'mine')>{{ $officer ? 'Mine' : 'Asked by me' }}</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        @if($officer)
            <div><label for="source" class="form-label">From</label>
                <select id="source" name="source" class="form-input"><option value="">Anywhere</option><option value="internal" @selected(($filters['source'] ?? '') === 'internal')>Units of the Service</option><option value="external" @selected(($filters['source'] ?? '') === 'external')>Outside the Service</option></select></div>
        @endif
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            <a href="{{ route('planning.requests.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> {{ $officer ? 'New request' : 'Ask for data' }}</a>
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Request</th><th>Subject</th><th>From</th><th>Needed by</th><th>Prepared by</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($requests as $r)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('planning.requests.show', $r) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $r->number }}</a><div class="text-xs text-gray-500">{{ $r->isExternal() ? 'Outside the Service' : 'Internal' }}</div></td>
                    <td class="min-w-48">{{ $r->subject }}</td>
                    <td class="min-w-40 text-sm">{{ $r->from() }}<div class="text-xs text-gray-500">{{ $r->created_at->format('j M Y') }}</div></td>
                    <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $r->isLate()])>{{ $r->needed_by?->format('j M Y') ?? '—' }}</td>
                    <td class="text-sm">{{ $r->assignee?->name ?? '—' }}</td>
                    <td><span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No requests here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $requests->links() }}</div>
    </section>
</x-app-layout>
