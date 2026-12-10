@php $me = auth()->user(); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Discipline">
    @foreach(array_filter([
        \App\Support\DisciplineAccess::seesAny($me) ? ['hr.discipline.index', 'Cases', 'hr.discipline.show'] : null,
        \App\Support\DisciplineAccess::issuesAny($me) ? ['hr.discipline.create', 'Issue a query', 'hr.discipline.create'] : null,
        \App\Support\DisciplineAccess::isOfficer($me) ? ['hr.cases-reports', 'Report', 'hr.cases-reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs($also); @endphp
        <a href="{{ route($route, $route === 'hr.cases-reports' ? ['report' => 'discipline'] : []) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    <span class="ml-auto self-center px-2 text-xs text-gray-500">Confidential: every opening of a case is logged.</span>
</nav>
