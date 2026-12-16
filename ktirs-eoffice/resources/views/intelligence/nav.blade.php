@php
    $u = auth()->user();
    $links = array_filter([
        ['intelligence.cases.index', ['intelligence.cases.*', 'intelligence.evidence.*'], 'Cases', \App\Support\IntelAccess::usesModule($u)],
        ['intelligence.tips.index', 'intelligence.tips.*', \App\Support\IntelAccess::handlesTips($u) ? 'Information received' : 'Information I gave', true],
        ['intelligence.report', 'intelligence.report', 'Report', \App\Support\IntelAccess::isManager($u)],
    ], fn ($l) => $l[3]);
@endphp
<nav aria-label="Intelligence" class="mb-5 flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 text-sm">
    <div class="flex flex-wrap gap-1">
        @foreach($links as [$route, $match, $label])
            <a href="{{ route($route) }}" @class(['-mb-px border-b-2 px-3 py-2', 'border-brand-700 font-semibold text-brand-800' => request()->routeIs(...(array) $match), 'border-transparent text-gray-600 hover:text-brand-700' => ! request()->routeIs(...(array) $match)])
               @if(request()->routeIs(...(array) $match)) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </div>
    <div class="flex gap-2 pb-2">
        <a href="{{ route('intelligence.tips.create') }}" class="btn-secondary btn-sm"><x-icon name="shield" class="h-4 w-4" /> Give information</a>
        @if(\App\Support\IntelAccess::canOpenCase($u))<a href="{{ route('intelligence.cases.create') }}" class="btn-primary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Open a case</a>@endif
    </div>
</nav>
