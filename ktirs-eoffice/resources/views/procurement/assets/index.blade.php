<x-app-layout title="Fixed assets">
    <x-slot name="header">Fixed-asset register</x-slot>
    @include('procurement.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Tag, name, serial number or place" class="form-input"></div>
        <div><label for="category" class="form-label">Category</label>
            <select id="category" name="category" class="form-input"><option value="">Any</option>@foreach($categories as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="condition" class="form-label">Condition</label>
            <select id="condition" name="condition" class="form-input"><option value="">Any</option>@foreach($conditions as $v => $l)<option value="{{ $v }}" @selected(($filters['condition'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input"><option value="held" @selected($filters['status'] === 'held')>Held (not disposed of)</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach<option value="all" @selected($filters['status'] === 'all')>All</option></select></div>
        @if($units->isNotEmpty())
            <div><label for="directorate_id" class="form-label">Department</label>
                <select id="directorate_id" name="directorate_id" class="form-input"><option value="">Any</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected(($filters['directorate_id'] ?? '') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        @endif
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($officer)<a href="{{ route('procurement.assets.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Enter an asset</a>@endif
        </div>
    </form>

    <p class="mb-3 text-sm text-gray-600">{{ number_format($count) }} {{ $count === 1 ? 'asset' : 'assets' }}, cost ₦{{ number_format($value, 2) }}. Computers and other ICT equipment are in ICT's equipment register; vehicles in the fleet register.</p>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Tag</th><th>Asset</th><th>Where</th><th>Custodian</th><th class="text-right">Cost (₦)</th><th>Condition</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($assets as $a)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('procurement.assets.show', $a) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $a->tag }}</a></td>
                    <td class="min-w-44">{{ $a->name }}<div class="text-xs text-gray-500">{{ $a->category->shortLabel() }}{{ $a->make_model ? ' · '.$a->make_model : '' }}</div></td>
                    <td class="min-w-40">{{ $a->whereabouts() ?: '—' }}</td>
                    <td>{{ $a->custodian?->name ?? '—' }}</td>
                    <td class="whitespace-nowrap text-right">{{ $a->cost !== null ? number_format((float) $a->cost, 2) : '—' }}</td>
                    <td><span class="badge {{ $a->condition->badgeClasses() }}">{{ $a->condition->label() }}</span></td>
                    <td><span class="badge whitespace-normal {{ $a->status->badgeClasses() }}">{{ $a->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No assets here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $assets->links() }}</div>
    </section>
</x-app-layout>
