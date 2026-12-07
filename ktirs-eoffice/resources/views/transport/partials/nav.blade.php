@php $me = auth()->user(); $all = $me->canSeeAllTransport(); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Transport">
    @foreach(array_filter([
        ['transport.trips.index', $me->isTransportOfficer() ? 'Vehicle requests' : 'My vehicle requests', 'transport.trips.*'],
        $all ? ['transport.fleet.index', 'Fleet', 'transport.fleet.*'] : null,
        $all ? ['transport.drivers.index', 'Drivers', 'transport.drivers.*'] : null,
        $all ? ['transport.fuel.index', 'Fuel', 'transport.fuel.*'] : null,
        $all ? ['transport.jobs.index', 'Maintenance', 'transport.jobs.*'] : null,
        $me->canSeeUnitTrips() ? ['transport.reports', 'Reports', 'transport.reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs(...(array) $also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
