<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Road taxes">
    @foreach([
        ['road-taxes.vehicles.index', 'Vehicles', 'road-taxes.vehicles.*'],
        ['road-taxes.papers.index', 'Papers issued', 'road-taxes.papers.*'],
        ['road-taxes.plates.index', 'Plates', 'road-taxes.plates.*'],
        ['road-taxes.collections.index', 'Collections & banking', 'road-taxes.collections.*'],
        ['road-taxes.offences.index', 'Offences', 'road-taxes.offences.*'],
        ['road-taxes.agents.index', 'Agents', 'road-taxes.agents.*'],
        ['road-taxes.fees.index', 'Fees', 'road-taxes.fees.*'],
        ['road-taxes.lists.index', 'Lists', 'road-taxes.lists.*'],
        ['road-taxes.reports', 'Reports', 'road-taxes.reports'],
    ] as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs($also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
