@php $me = auth()->user(); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Travel">
    @foreach(array_filter([
        ['travel.index', 'Travel requests', ['travel.index', 'travel.show']],
        ['travel.create', 'Ask to travel', 'travel.create'],
        ['travel.rates.index', 'Rates and settings', 'travel.rates.*'],
        \App\Http\Controllers\Travel\TravelReportController::allowed($me) ? ['travel.reports', 'Reports', 'travel.reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs(...(array) $also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
