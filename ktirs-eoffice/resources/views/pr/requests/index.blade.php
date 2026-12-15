<x-app-layout title="Requests to Public Relations">
    <x-slot name="header">Requests to Public Relations</x-slot>
    @include('pr.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number or subject" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="open" @selected($filters['status'] === 'open')>Open</option>
                <option value="mine" @selected($filters['status'] === 'mine')>{{ $officer ? 'Mine (asked or handled)' : 'Asked by me' }}</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        <div><label for="kind" class="form-label">Asked for</label>
            <select id="kind" name="kind" class="form-input"><option value="">Anything</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            <a href="{{ route('pr.requests.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Ask Public Relations</a>
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Request</th><th>Subject</th><th>Asked by</th><th>Needed by</th><th>Handled by</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($requests as $r)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('pr.requests.show', $r) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $r->number }}</a><div class="text-xs text-gray-500">{{ $r->kind->label() }}</div></td>
                    <td class="min-w-48">{{ $r->subject }}</td>
                    <td class="min-w-40">{{ $r->requester?->name }}<div class="text-xs text-gray-500">{{ $r->directorate?->name }} · {{ $r->created_at->format('j M Y') }}</div></td>
                    <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $r->isOpen() && $r->needed_by?->lt(today())])>{{ $r->needed_by?->format('j M Y') ?? '—' }}</td>
                    <td>{{ $r->handler?->name ?? '—' }}</td>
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
