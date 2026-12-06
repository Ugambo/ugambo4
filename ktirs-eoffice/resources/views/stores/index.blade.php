<x-app-layout title="Stores">
    <x-slot name="header">Stores</x-slot>
    @include('stores.partials.nav')

    @if($canManage)
        <div class="mb-4 flex flex-wrap gap-2">
            <a href="{{ route('stores.vouchers.create', 'receipt') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Receive goods</a>
            <a href="{{ route('stores.requisitions.index') }}" class="btn-secondary">Issue against a requisition</a>
            <a href="{{ route('stores.vouchers.create', 'return') }}" class="btn-secondary">Return to store</a>
            <a href="{{ route('stores.vouchers.create', 'transfer') }}" class="btn-secondary">Transfer</a>
            <a href="{{ route('stores.vouchers.create', 'adjustment') }}" class="btn-secondary">Adjustment / write-off</a>
            <a href="{{ route('stores.count.create') }}" class="btn-secondary">Stock count</a>
        </div>
    @endif

    @if($stores->isEmpty())
        <div class="card p-6 text-sm text-gray-600">
            No stores have been set up yet.
            @if($canManage)<a href="{{ route('stores.create') }}" class="text-brand-700 underline">Add the first store</a>, then <a href="{{ route('stores.items.import') }}" class="text-brand-700 underline">import the catalogue with opening balances</a>.@else A storekeeper sets them up.@endif
        </div>
    @endif

    <section class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Stores">
        @foreach($stores as $s)
            <div class="card p-4 {{ $s['store']->is_active ? '' : 'opacity-60' }}">
                <div class="flex items-baseline justify-between gap-2">
                    <h3 class="font-semibold text-gray-900">{{ $s['store']->name }}</h3>
                    <span class="font-mono text-xs text-gray-500">{{ $s['store']->code }}</span>
                </div>
                <p class="text-xs text-gray-500">{{ $s['store']->location ?: '—' }} · Keeper: {{ $s['store']->keeper?->name ?? 'not set' }}</p>
                <dl class="mt-3 grid grid-cols-3 gap-2 text-sm">
                    <div><dt class="text-gray-500">Items</dt><dd class="text-lg font-bold">{{ $s['items'] }}</dd></div>
                    <div class="col-span-2"><dt class="text-gray-500">Value</dt><dd class="text-lg font-bold">₦{{ number_format($s['value'], 2) }}</dd></div>
                </dl>
                <p class="mt-2 text-sm">
                    <a href="{{ route('stores.items.index', ['store' => $s['store']->id, 'stock' => 'low']) }}" @class(['hover:underline', 'font-semibold text-red-700' => $s['low'], 'text-gray-500' => ! $s['low']])>{{ $s['low'] }} to reorder</a>
                </p>
            </div>
        @endforeach
    </section>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2 [&>*]:min-w-0">
        <section class="card">
            <div class="card-header"><h3 class="font-semibold">Requisitions waiting for the store</h3><a href="{{ route('stores.requisitions.index') }}" class="text-sm text-brand-700 hover:underline">All</a></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse($awaiting as $d)
                    <li class="flex items-baseline justify-between gap-3 px-4 py-2">
                        <span class="min-w-0">
                            <a href="{{ $canManage ? route('stores.requisitions.issue', $d) : route('documents.show', $d) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $d->reference }}</a>
                            <span class="block truncate text-gray-700">{{ $d->subject }} · {{ $d->creator?->name }}</span>
                        </span>
                        <span class="shrink-0 text-right text-xs text-gray-500">
                            <span class="badge {{ $d->store_status->badgeClasses() }}">{{ $d->store_status->label() }}</span>
                            <span class="block">approved {{ $d->approved_at?->format('j M') }}</span>
                        </span>
                    </li>
                @empty
                    <li class="px-4 py-3 text-gray-500">Nothing is waiting.</li>
                @endforelse
            </ul>
        </section>

        <section class="card">
            <div class="card-header"><h3 class="font-semibold">At or below the reorder level ({{ $lowCount }})</h3><a href="{{ route('stores.reports', 'reorder') }}" class="text-sm text-brand-700 hover:underline">Reorder report</a></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse($low as $l)
                    <li class="flex items-baseline justify-between gap-3 px-4 py-2">
                        <a href="{{ route('stores.items.show', $l->item) }}" class="min-w-0 truncate hover:underline"><span class="font-mono text-xs text-gray-500">{{ $l->item->code }}</span> {{ $l->item->name }}</a>
                        <span class="shrink-0 text-xs"><span @class(['font-semibold', 'text-red-700' => (float) $l->quantity <= 0, 'text-gold-800' => (float) $l->quantity > 0])>{{ \App\Services\Stores\StoreService::qty($l->quantity) }} {{ $l->item->unit }}</span> <span class="text-gray-500">at {{ $l->store->code }} (reorder {{ \App\Services\Stores\StoreService::qty($l->item->reorder_level) }})</span></span>
                    </li>
                @empty
                    <li class="px-4 py-3 text-gray-500">Every item is above its reorder level.</li>
                @endforelse
            </ul>
        </section>

        @if($pending->isNotEmpty())
            <section class="card xl:col-span-2">
                <div class="card-header"><h3 class="font-semibold">Waiting for approval</h3></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach($pending as $v)
                        <li class="flex flex-wrap items-baseline justify-between gap-3 px-4 py-2">
                            <span><a href="{{ route('stores.vouchers.show', $v) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $v->number }}</a>
                                {{ $v->kind->label() }} at {{ $v->store->name }} · recorded by {{ $v->recorder->name }} on {{ $v->occurred_at->format('j M') }}</span>
                            @if(in_array($v->store_id, $approves, true) && $v->recorded_by !== auth()->id())<a href="{{ route('stores.vouchers.show', $v) }}" class="btn-primary btn-sm">Review</a>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="card xl:col-span-2">
            <div class="card-header"><h3 class="font-semibold">Latest vouchers</h3><a href="{{ route('stores.vouchers.index') }}" class="text-sm text-brand-700 hover:underline">Voucher register</a></div>
            @include('stores.vouchers.partials.table', ['vouchers' => $recent])
        </section>
    </div>
</x-app-layout>
