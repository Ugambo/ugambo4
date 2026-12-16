@php $me = auth()->user(); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Planning">
    @foreach(array_filter([
        \App\Support\PlanningAccess::seesPlan($me) ? ['planning.plans.index', 'Annual plan', 'planning.plans.*'] : null,
        ['planning.requests.index', 'Requests for data', 'planning.requests.*'],
        \App\Support\PlanningAccess::seesKpis($me) ? ['planning.kpis.index', 'KPIs', 'planning.kpis.*'] : null,
        \App\Support\PlanningAccess::isOfficer($me) || \App\Support\PlanningAccess::seesResearch($me) ? ['planning.research.index', 'Research', 'planning.research.*'] : null,
        \App\Support\PlanningAccess::seesForecasts($me) || $me->isEc() ? ['planning.forecasts.index', 'Revenue forecasts', 'planning.forecasts.*'] : null,
        \App\Support\PlanningAccess::seesFigures($me) ? ['figures', 'Figures for the EC', 'figures'] : null,
        \App\Support\PlanningAccess::seesAll($me) ? ['planning.reports', 'Reports', 'planning.reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs($also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
