@php $u = auth()->user(); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Stores">
    @foreach(array_filter([
        ['stores.index', 'Overview', true],
        ['stores.requisitions.index', 'Requisitions', true],
        ['stores.items.index', 'Items', true],
        ['stores.vouchers.index', 'Vouchers', true],
        ['stores.count.create', 'Stock count', $u->canManageStores()],
        ['stores.reports', 'Reports', true],
        ['stores.setup', 'Stores', $u->canManageStores()],
    ], fn ($t) => $t[2]) as [$route, $label])
        @php $on = request()->routeIs($route) || request()->routeIs(str_replace('.index', '', $route).'.*') && $route !== 'stores.index'; @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
