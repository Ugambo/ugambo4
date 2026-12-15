@php $me = auth()->user(); $secAll = \App\Support\SecurityAccess::seesAll($me); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Security">
    @foreach(array_filter([
        $secAll ? ['security.gate.index', 'Gate log', 'security.gate.*'] : null,
        ['security.passes.index', 'Gate passes', 'security.passes.*'],
        ['security.incidents.index', 'Incidents', 'security.incidents.*'],
        $secAll ? ['security.keys.index', 'Keys', 'security.keys.*'] : null,
        $secAll ? ['security.reports', 'Reports', 'security.reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs($also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
