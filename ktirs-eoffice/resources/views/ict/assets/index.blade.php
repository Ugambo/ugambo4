<x-app-layout title="ICT asset register">
    <x-slot name="header">ICT asset register</x-slot>
    @include('ict.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Tag, serial number, make, holder or room" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="active" @selected($filters['status'] === 'active')>On the register</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All, disposed included</option></select></div>
        <div><label for="category" class="form-label">Kind</label>
            <select id="category" name="category" class="form-input"><option value="">Any</option>
                @foreach($categories as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="directorate" class="form-label">Department</label>
            <select id="directorate" name="directorate" class="form-input"><option value="">Any</option>
                @foreach($directorates as $d)<option value="{{ $d->id }}" @selected((int) ($filters['directorate'] ?? 0) === $d->id)>{{ $d->name }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-1">
            <button class="btn-secondary">Show</button>
            @if($officer)<a href="{{ route('ict.assets.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Add equipment</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Tag</th><th>Item</th><th>With</th><th>Where</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($assets as $a)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('ict.assets.show', $a) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $a->tag }}</a></td>
                    <td class="min-w-48">{{ trim($a->make.' '.$a->model) }}<div class="text-xs text-gray-500">{{ $a->category->label() }}@if($a->serial_number) · S/N {{ $a->serial_number }}@endif</div></td>
                    <td>{{ $a->holder?->name ?? '—' }}@if($a->holder && ! $a->holder->is_active)<div class="text-xs font-medium text-red-700">has left</div>@endif</td>
                    <td>{{ $a->whereabouts() }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $a->status->badgeClasses() }}">{{ $a->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">No equipment matches.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $assets->links() }}</div>
    </section>
</x-app-layout>
