@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Taxpayers">
    <x-slot name="header">Taxpayers</x-slot>
    @include('tax-admin.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, TIN or phone" class="form-input"></div>
        <div><label for="type" class="form-label">Kind</label>
            <select id="type" name="type" class="form-input"><option value="">All</option>@foreach($types as $v => $l)<option value="{{ $v }}" @selected(($filters['type'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="office" class="form-label">Office</label>
            <select id="office" name="office" class="form-input"><option value="">All</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) ($filters['office'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($canAdd)<a href="{{ route('tax-admin.taxpayers.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Add a taxpayer</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Taxpayer</th><th>TIN</th><th>Kind</th><th>Office</th><th class="text-right">Assessed, standing</th></tr></thead>
            <tbody>
            @forelse($taxpayers as $t)
                <tr>
                    <td><a href="{{ route('tax-admin.taxpayers.show', $t) }}" class="font-medium text-brand-700 hover:underline">{{ $t->name }}</a>@unless($t->is_active) <span class="badge bg-gray-100 text-gray-600">Inactive</span>@endunless<div class="text-xs text-gray-500">{{ $t->phone }}</div></td>
                    <td class="font-mono text-xs">{{ $t->tin ?? '—' }}</td>
                    <td>{{ $t->type->label() }}</td>
                    <td>{{ $t->office?->name }}</td>
                    <td class="text-right tabular-nums">{{ $t->owed ? $n($t->owed) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">No taxpayers match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $taxpayers->links() }}</div>
    </section>
</x-app-layout>
