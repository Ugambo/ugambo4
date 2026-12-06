@php $q = fn ($n) => \App\Services\Stores\StoreService::qty($n); @endphp
<x-app-layout title="Stock count">
    <x-slot name="header">Stock count</x-slot>
    @include('stores.partials.nav')

    <p class="mb-4 max-w-3xl text-sm text-gray-600">Count what is physically on the shelves and enter it. Leave an item blank if it was not counted. Differences from the records go to
        {{ $store?->approver()?->name ?? 'the approver' }} for approval; stock changes only then. Print this page to use as the count sheet.</p>

    @if(! $store)
        <div class="card p-5 text-sm text-gray-600">Set up a store first.</div>
    @else
    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-5 print:hidden">
        <div><label for="store" class="form-label">Store</label>
            <select id="store" name="store" class="form-input">@foreach($stores as $s)<option value="{{ $s->id }}" @selected($s->id === $store->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div><label for="category" class="form-label">Category</label>
            <select id="category" name="category" class="form-input"><option value="">All</option>@foreach($categories as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <label class="flex items-end gap-2 pb-2 text-sm"><input type="checkbox" name="all" value="1" @checked($filters['all'] ?? false) class="rounded border-gray-300 text-brand-700"> Include items this store has never held</label>
        <div class="flex items-end gap-2"><button class="btn-secondary">Show</button><button type="button" onclick="window.print()" class="btn-secondary">Print sheet</button></div>
    </form>

    <form method="POST" action="{{ route('stores.count.store') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="store_id" value="{{ $store->id }}">
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>Code</th><th>Item</th><th>Unit</th><th>Shelf / bin</th><th class="text-right">On record</th><th class="w-36">Counted</th></tr></thead>
                <tbody>
                @forelse($items as $item)
                    @php $level = $levels[$item->id] ?? null; @endphp
                    <tr>
                        <td class="font-mono text-xs">{{ $item->code }}</td>
                        <td>{{ $item->name }}</td>
                        <td>{{ $item->unit }}</td>
                        <td>{{ $level?->bin_location ?: '—' }}</td>
                        <td class="text-right tabular-nums">{{ $q($level?->quantity ?? 0) }}</td>
                        <td><input name="counted[{{ $item->id }}]" type="number" step="0.01" min="0" value="{{ old('counted.'.$item->id) }}" class="form-input mt-0 py-1" aria-label="Counted {{ $item->name }}"></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-gray-500">This store holds no items yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @error('counted')<p class="form-error">{{ $message }}</p>@enderror
        <div class="card p-4 print:hidden">
            <label for="notes" class="form-label">Notes</label>
            <textarea id="notes" name="notes" rows="2" class="form-input" placeholder="Who counted, who witnessed, anything found">{{ old('notes') }}</textarea>
        </div>
        <div class="print:hidden"><button class="btn-primary">Record the count</button></div>
    </form>
    @endif
</x-app-layout>
