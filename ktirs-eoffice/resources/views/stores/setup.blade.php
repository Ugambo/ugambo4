<x-app-layout title="Stores set-up">
    <x-slot name="header">Stores</x-slot>
    @include('stores.partials.nav')

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">Each store has a keeper, who is told when a requisition to it is approved. The Director of its directorate (or the EC, if none) approves its adjustments and count differences.</p>
        <a href="{{ route('stores.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add a store</a>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Code</th><th>Store</th><th>Location</th><th>Keeper</th><th>Approves adjustments</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($stores as $s)
                <tr>
                    <td class="font-mono text-xs">{{ $s->code }}</td>
                    <td class="font-medium">{{ $s->name }}</td>
                    <td>{{ $s->location ?: '—' }}</td>
                    <td>{{ $s->keeper?->name ?? 'Any storekeeper' }}</td>
                    <td>{{ $s->approver()?->name ?? '—' }} <span class="text-xs text-gray-500">{{ $s->directorate ? '(Director, '.$s->directorate->abbreviation.')' : '(EC)' }}</span></td>
                    <td>{!! $s->is_active ? '<span class="badge bg-brand-100 text-brand-800">Active</span>' : '<span class="badge bg-gray-100 text-gray-700">Closed</span>' !!}</td>
                    <td class="text-right"><a href="{{ route('stores.edit', $s) }}" class="text-sm text-brand-700 hover:underline">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No stores yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-app-layout>
