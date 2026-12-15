<x-app-layout title="Security incidents">
    <x-slot name="header">Security incidents</x-slot>
    @include('security.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-7">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, place or words" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="open" @selected($filters['status'] === 'open')>Open</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All {{ $all ? '' : 'I reported' }}</option></select></div>
        <div><label for="kind" class="form-label">Kind</label><select id="kind" name="kind" class="form-input"><option value="">Any</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="severity" class="form-label">Severity</label><select id="severity" name="severity" class="form-input"><option value="">Any</option>@foreach($severities as $v => $l)<option value="{{ $v }}" @selected(($filters['severity'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            <a href="{{ route('security.incidents.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Report an incident</a>
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Incident</th><th>What</th><th>When and where</th><th>Reported by</th><th>Investigated by</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($incidents as $i)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('security.incidents.show', $i) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $i->number }}</a></td>
                    <td class="min-w-40">{{ $i->kind->label() }} <span class="badge {{ $i->severity->badgeClasses() }}">{{ $i->severity->label() }}</span></td>
                    <td class="min-w-48">{{ $i->occurred_at->format('j M Y, H:i') }}<div class="text-xs text-gray-500">{{ $i->location }}</div></td>
                    <td>{{ $i->reporter?->name }}</td>
                    <td>{{ $i->assignee?->name ?? '—' }}</td>
                    <td><span class="badge {{ $i->status->badgeClasses() }}">{{ $i->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No incidents here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $incidents->links() }}</div>
    </section>
</x-app-layout>
