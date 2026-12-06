<x-app-layout :title="$item->code.' '.$item->name">
    <x-slot name="header">{{ $item->name }}</x-slot>
    @include('stores.partials.nav')

    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="font-mono text-sm text-gray-500">{{ $item->code }}</p>
            <p class="text-sm text-gray-600">{{ $item->category->label() }} · Unit: {{ $item->unit }} · Reorder level: {{ \App\Services\Stores\StoreService::qty($item->reorder_level) }}
                @unless($item->is_active)<span class="badge ml-1 bg-gray-100 text-gray-700">No longer stocked</span>@endunless</p>
            @if($item->description)<p class="mt-1 text-sm text-gray-700">{{ $item->description }}</p>@endif
        </div>
        @if($canManage)
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('stores.vouchers.create', ['kind' => 'receipt', 'item' => $item->id]) }}" class="btn-primary">Receive</a>
                <a href="{{ route('stores.vouchers.create', ['kind' => 'adjustment', 'item' => $item->id]) }}" class="btn-secondary">Adjust</a>
                <a href="{{ route('stores.items.edit', $item) }}" class="btn-secondary">Edit</a>
            </div>
        @endif
    </div>

    <section class="card mb-6">
        <div class="card-header"><h2 class="font-semibold">In each store</h2></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Store</th><th class="text-right">Quantity</th><th class="text-right">Average cost</th><th class="text-right">Value</th><th>Shelf / bin</th><th></th></tr></thead>
                <tbody>
                @forelse($levels as $l)
                    <tr>
                        <td class="font-medium">{{ $l->store->name }}</td>
                        <td @class(['text-right tabular-nums font-semibold', 'text-red-700' => (float) $l->quantity <= 0])>{{ \App\Services\Stores\StoreService::qty($l->quantity) }}</td>
                        <td class="text-right tabular-nums">₦{{ number_format((float) $l->average_cost, 2) }}</td>
                        <td class="text-right tabular-nums">₦{{ number_format($l->value(), 2) }}</td>
                        <td>
                            @if($canManage)
                                <form method="POST" action="{{ route('stores.items.bin', [$item, $l]) }}" class="flex gap-1">
                                    @csrf @method('PUT')
                                    <input name="bin_location" value="{{ $l->bin_location }}" class="form-input mt-0 w-28 py-1 text-xs" aria-label="Shelf or bin at {{ $l->store->name }}" placeholder="e.g. A3">
                                    <button class="btn-secondary btn-sm">Save</button>
                                </form>
                            @else {{ $l->bin_location ?: '—' }} @endif
                        </td>
                        <td class="text-right"><a href="{{ route('stores.items.bin-card', ['item' => $item, 'store' => $l->store_id]) }}" class="text-sm text-brand-700 hover:underline">Bin card</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-gray-500">No store has received this item yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Latest movements</h2></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Date</th><th>Voucher</th><th>Store</th><th>Kind</th><th class="text-right">In</th><th class="text-right">Out</th><th class="text-right">Balance</th></tr></thead>
                <tbody>
                @forelse($movements as $m)
                    <tr>
                        <td class="whitespace-nowrap">{{ $m->moved_at->format('j M Y') }}</td>
                        <td class="font-mono text-xs"><a href="{{ route('stores.vouchers.show', $m->voucher) }}" class="text-brand-700 hover:underline">{{ $m->voucher->number }}</a></td>
                        <td>{{ $m->store->code }}</td>
                        <td>{{ $m->voucher->kind->shortLabel() }}@if($m->voucher->party) · {{ $m->voucher->party->name }}@endif</td>
                        <td class="text-right tabular-nums text-brand-800">{{ (float) $m->change > 0 ? \App\Services\Stores\StoreService::qty($m->change) : '' }}</td>
                        <td class="text-right tabular-nums text-orange-800">{{ (float) $m->change < 0 ? \App\Services\Stores\StoreService::qty(abs((float) $m->change)) : '' }}</td>
                        <td class="text-right tabular-nums font-medium">{{ \App\Services\Stores\StoreService::qty($m->balance_after) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-6 text-center text-gray-500">No movements yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-app-layout>
