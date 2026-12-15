@php
    $u = auth()->user();
    $links = array_filter([
        ['directives.index', ['directives.index', 'directives.show', 'directives.create'], 'Directives', true],
        ['tasks.index', 'tasks.*', 'Tasks', true],
        ['directives.report', 'directives.report', 'Report', \App\Support\DirectiveAccess::issues($u)],
    ], fn ($l) => $l[3]);
@endphp
<nav aria-label="Directives and tasks" class="mb-5 flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 text-sm">
    <div class="flex flex-wrap gap-1">
        @foreach($links as [$route, $match, $label])
            <a href="{{ route($route) }}" @class(['-mb-px border-b-2 px-3 py-2', 'border-brand-700 font-semibold text-brand-800' => request()->routeIs(...(array) $match), 'border-transparent text-gray-600 hover:text-brand-700' => ! request()->routeIs(...(array) $match)])
               @if(request()->routeIs(...(array) $match)) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </div>
    <div class="flex gap-2 pb-2">
        @if(\App\Support\DirectiveAccess::issuersFor($u)->isNotEmpty())<a href="{{ route('directives.create') }}" class="btn-secondary btn-sm"><x-icon name="megaphone" class="h-4 w-4" /> New directive</a>@endif
        <a href="{{ route('tasks.create') }}" class="btn-primary btn-sm"><x-icon name="plus" class="h-4 w-4" /> New task</a>
    </div>
</nav>
