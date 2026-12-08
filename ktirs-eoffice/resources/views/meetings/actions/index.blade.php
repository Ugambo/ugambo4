<x-app-layout title="Action points">
    <x-slot name="header">Action points from meetings</x-slot>
    @include('meetings.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="What is to be done, or who" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                @foreach(['mine' => 'Mine, still open', 'open' => 'All open', 'overdue' => 'Overdue', 'done' => 'Done', 'all' => 'All I can see'] as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
            </select></div>
        <div><label for="committee" class="form-label">Committee</label>
            <select id="committee" name="committee" class="form-input"><option value="">Any</option>@foreach($committees as $c)<option value="{{ $c->id }}" @selected((int) ($filters['committee'] ?? 0) === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="col-span-2 flex items-end"><button class="btn-secondary">Show</button></div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Action</th><th>Owner</th><th>Meeting</th><th>State</th></tr></thead>
            <tbody>
            @forelse($actions as $a)
                <tr>
                    <td class="min-w-64"><a href="{{ route('meetings.actions.show', $a) }}" class="text-brand-700 hover:underline">{{ \Illuminate\Support\Str::limit($a->description, 160) }}</a></td>
                    <td class="min-w-32">{{ $a->owner->name }}</td>
                    <td class="min-w-40">{{ $a->meeting->committee->name }}<div class="text-xs text-gray-500">{{ $a->meeting->starts_at->format('j M Y') }}</div></td>
                    <td class="whitespace-nowrap"><span class="badge {{ $a->stateClasses() }}">{{ $a->stateLabel() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-6 text-center text-gray-500">No action points here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $actions->links() }}</div>
    </section>
</x-app-layout>
