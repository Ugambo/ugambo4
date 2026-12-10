<x-app-layout title="Suppliers">
    <x-slot name="header">Suppliers register</x-slot>
    @include('procurement.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, RC/BN or TIN" class="form-input"></div>
        <div><label for="category" class="form-label">Supplies</label>
            <select id="category" name="category" class="form-input"><option value="">Anything</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input">@foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach<option value="all" @selected($filters['status'] === 'all')>All</option></select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($officer)<a href="{{ route('procurement.suppliers.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Add a supplier</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Supplier</th><th>RC/BN · TIN</th><th>Supplies</th><th>Contact</th><th class="text-right">Orders</th><th class="text-right">Value (₦)</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($suppliers as $s)
                <tr>
                    <td class="min-w-48"><a href="{{ route('procurement.suppliers.show', $s) }}" class="text-brand-700 hover:underline">{{ $s->name }}</a></td>
                    <td class="whitespace-nowrap text-xs">{{ $s->registration_number ?: '—' }}<div class="text-gray-500">{{ $s->tin ?: '—' }}</div></td>
                    <td>{{ $s->categoryLabels() }}</td>
                    <td class="min-w-36">{{ $s->contact_person }}<div class="text-xs text-gray-500">{{ $s->phone }}</div></td>
                    <td class="text-right">{{ $s->orders_count }}</td>
                    <td class="whitespace-nowrap text-right">{{ number_format((float) $s->ordered_total, 2) }}</td>
                    <td><span class="badge {{ $s->status->badgeClasses() }}">{{ $s->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No suppliers here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $suppliers->links() }}</div>
    </section>
</x-app-layout>
