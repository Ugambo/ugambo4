<x-app-layout title="Store items">
    <x-slot name="header">Store items</x-slot>
    @include('stores.partials.nav')

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">The catalogue of everything the stores keep. {{ number_format($items->total()) }} match.</p>
        @if($canManage)
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('stores.items.import') }}" class="btn-secondary">Import from Excel (CSV)</a>
                <a href="{{ route('stores.items.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add an item</a>
            </div>
        @endif
    </div>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Code or name"></div>
        <div class="col-span-2 lg:col-span-1">
            <label for="category" class="form-label">Category</label>
            <select id="category" name="category" class="form-input"><option value="">All</option>
                @foreach($categories as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach</select>
        </div>
        <div>
            <label for="store" class="form-label">Store</label>
            <select id="store" name="store" class="form-input"><option value="">All stores</option>
                @foreach($stores as $v => $l)<option value="{{ $v }}" @selected((string) ($filters['store'] ?? '') === (string) $v)>{{ $l }}</option>@endforeach</select>
        </div>
        <div>
            <label for="stock" class="form-label">Show</label>
            <select id="stock" name="stock" class="form-input">
                <option value="">All items</option>
                <option value="low" @selected(($filters['stock'] ?? '') === 'low')>To reorder</option>
                <option value="out" @selected(($filters['stock'] ?? '') === 'out')>Out of stock</option>
                <option value="inactive" @selected(($filters['stock'] ?? '') === 'inactive')>No longer stocked</option>
            </select>
        </div>
        <div class="col-span-2 flex items-end gap-2 lg:col-span-1"><button class="btn-primary">Filter</button><a href="{{ route('stores.items.index') }}" class="btn-secondary">Clear</a></div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Code</th><th>Item</th><th>Category</th><th>Unit</th><th class="text-right">In stock</th><th class="text-right">Reorder level</th><th class="text-right">Value</th></tr></thead>
            <tbody>
            @forelse($items as $item)
                @php $qty = (float) $item->levels->sum('quantity'); $value = $item->levels->sum(fn ($l) => $l->value()); $low = (float) $item->reorder_level > 0 && $qty <= (float) $item->reorder_level; @endphp
                <tr>
                    <td class="whitespace-nowrap font-mono text-xs"><a href="{{ route('stores.items.show', $item) }}" class="text-brand-700 hover:underline">{{ $item->code }}</a></td>
                    <td class="font-medium">{{ $item->name }}</td>
                    <td class="text-gray-600">{{ $item->category->label() }}</td>
                    <td>{{ $item->unit }}</td>
                    <td @class(['text-right tabular-nums', 'font-semibold text-red-700' => $qty <= 0, 'font-semibold text-gold-800' => $low && $qty > 0])>{{ \App\Services\Stores\StoreService::qty($qty) }}</td>
                    <td class="text-right tabular-nums text-gray-600">{{ \App\Services\Stores\StoreService::qty($item->reorder_level) }}</td>
                    <td class="text-right tabular-nums">₦{{ number_format($value, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No items match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $items->links() }}</div>
</x-app-layout>
