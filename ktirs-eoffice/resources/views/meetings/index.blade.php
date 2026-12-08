<x-app-layout title="Meetings">
    <x-slot name="header">Meetings</x-slot>
    @include('meetings.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, title, agenda or minutes" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                @foreach(['upcoming' => 'Coming up', 'minutes' => 'Minutes not yet approved', 'past' => 'Past meetings', 'all' => 'All'] as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
            </select></div>
        <div><label for="committee" class="form-label">Committee</label>
            <select id="committee" name="committee" class="form-input"><option value="">Any</option>@foreach($committees as $c)<option value="{{ $c->id }}" @selected((int) ($filters['committee'] ?? 0) === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($canCall)<a href="{{ route('meetings.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Call a meeting</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Meeting</th><th>Committee</th><th>When and where</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($meetings as $m)
                <tr>
                    <td class="min-w-48"><a href="{{ route('meetings.show', $m) }}" class="font-medium text-brand-700 hover:underline">{{ $m->title }}</a><div class="font-mono text-xs text-gray-500">{{ $m->number }}</div></td>
                    <td class="min-w-40">{{ $m->committee->name }}</td>
                    <td class="whitespace-nowrap">{{ $m->starts_at->format('D j M Y, H:i') }}<div class="text-xs text-gray-500">{{ $m->venue }}</div></td>
                    <td class="whitespace-nowrap"><span class="badge {{ $m->status->badgeClasses() }}">{{ $m->status->label() }}</span>
                        @if($m->minutesLate())<div><span class="badge bg-red-100 text-red-800">Minutes late</span></div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-6 text-center text-gray-500">No meetings here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $meetings->links() }}</div>
    </section>
</x-app-layout>
