@php
    $me = auth()->user(); $pAll = \App\Support\ProcurementAccess::seesAll($me);
    $pHead = \App\Support\ProcurementAccess::directorateIds($me) !== [] || \App\Support\ProcurementAccess::unitIds($me) !== [];
@endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Procurement">
    @foreach(array_filter([
        ['procurement.requests.index', 'Purchase requests', 'procurement.requests.*'],
        $pAll || $pHead || \App\Support\ProcurementAccess::receivesGoods($me) ? ['procurement.orders.index', 'Orders and contracts', 'procurement.orders.*'] : null,
        $pAll ? ['procurement.suppliers.index', 'Suppliers', 'procurement.suppliers.*'] : null,
        \App\Support\ProcurementAccess::seesAssets($me) ? ['procurement.assets.index', 'Fixed assets', 'procurement.assets.*'] : null,
        \App\Support\ProcurementAccess::isOfficer($me) || $pAll ? ['procurement.maintenance', 'Maintenance', 'procurement.maintenance'] : null,
        $pAll || \App\Support\ProcurementAccess::directorateIds($me) !== [] ? ['procurement.reports', 'Reports', 'procurement.reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs(...(array) $also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
