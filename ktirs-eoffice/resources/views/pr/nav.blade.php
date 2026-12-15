@php $me = auth()->user(); $prAll = \App\Support\PrAccess::seesAll($me); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Public Relations">
    @foreach(array_filter([
        ['pr.requests.index', 'Requests', 'pr.requests.*'],
        ['pr.releases.index', 'Press releases', 'pr.releases.*'],
        $prAll ? ['pr.campaigns.index', 'Campaigns', 'pr.campaigns.*'] : null,
        $prAll ? ['pr.calendar.index', 'Calendar', 'pr.calendar.*'] : null,
        \App\Support\PrAccess::seesCoverage($me) ? ['pr.coverage.index', 'Media coverage', 'pr.coverage.*'] : null,
        $prAll ? ['pr.reports', 'Reports', 'pr.reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs($also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
