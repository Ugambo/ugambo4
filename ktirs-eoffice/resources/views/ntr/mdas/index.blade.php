<x-app-layout title="MDAs collecting non-tax revenue">
    <x-slot name="header">MDAs collecting non-tax revenue</x-slot>
    @include('ntr.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, short name or fee" class="form-input"></div>
        <div><label for="show" class="form-label">Show</label>
            <select id="show" name="show" class="form-input">
                @foreach(['active' => 'Active', 'behind' => 'Behind with returns', 'inactive' => 'No longer collecting', 'all' => 'All'] as $v => $l)<option value="{{ $v }}" @selected($filters['show'] === $v)>{{ $l }}</option>@endforeach
            </select></div>
        <div><label for="kind" class="form-label">Kind</label>
            <select id="kind" name="kind" class="form-input"><option value="">Any</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="officer" class="form-label">Desk officer</label>
            <select id="officer" name="officer" class="form-input"><option value="">Anyone</option>@foreach($officers as $o)<option value="{{ $o->id }}" @selected((int) ($filters['officer'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div class="flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($officer)<a href="{{ route('ntr.mdas.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Add an MDA</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>MDA</th><th>Kind</th><th>Returns</th><th>Last return</th><th>Outstanding</th><th>Desk officer</th></tr></thead>
            <tbody>
            @forelse($mdas as $m)
                @php $due = $outstanding[$m->id]; @endphp
                <tr>
                    <td class="min-w-56"><a href="{{ route('ntr.mdas.show', $m) }}" class="font-medium text-brand-700 hover:underline">{{ $m->name }}</a>
                        <div class="text-xs text-gray-500">{{ $m->abbreviation }}{{ $m->abbreviation && $m->parent ? ' · ' : '' }}{{ $m->parent }}{{ $m->is_active ? '' : ' · no longer collecting' }}</div></td>
                    <td class="text-sm">{{ $m->kind->label() }}</td>
                    <td class="text-sm">{{ $m->isQuarterly() ? 'Quarterly' : 'Monthly' }}</td>
                    <td class="whitespace-nowrap text-sm">{{ $m->returns->first()?->periodLabel() ?? 'None yet' }}</td>
                    <td>@if($due)<span class="badge bg-red-100 text-red-800">{{ count($due) }} outstanding</span><div class="text-xs text-gray-500">from {{ $m->periodLabel($due[0][0], $due[0][1]) }}</div>@else<span class="text-sm text-gray-500">Up to date</span>@endif</td>
                    <td class="text-sm">{{ $m->deskOfficer?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No MDAs here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
    <p class="mt-3 text-xs text-gray-500">A return is outstanding once the {{ \App\Support\NtrAccess::dueDayLabel() }} of the month after its period has passed (a setting).</p>
</x-app-layout>
