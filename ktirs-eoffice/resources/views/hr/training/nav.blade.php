@php $me = auth()->user(); $reportsOk = \App\Support\TrainingAccess::seesAll($me); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Training">
    @foreach(array_filter([
        ['hr.training.index', 'Training plan', 'hr.training.programmes.*'],
        ['hr.training.nominations.index', 'Nominations and my training', 'hr.training.nominations.*'],
        $reportsOk ? ['hr.cases-reports', 'Reports', 'hr.cases-reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs($also); @endphp
        <a href="{{ route($route, $route === 'hr.cases-reports' ? ['report' => 'training'] : []) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
