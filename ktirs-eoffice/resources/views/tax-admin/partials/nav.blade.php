<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Tax administration">
    @foreach([
        ['tax-admin.taxpayers.index', 'Taxpayers', 'tax-admin.taxpayers.*'],
        ['tax-admin.assessments.index', 'Assessments', 'tax-admin.assessments.*'],
        ['tax-admin.objections.index', 'Objections', 'tax-admin.objections.*'],
        ['tax-admin.tcc.index', 'Clearance certificates', 'tax-admin.tcc.*'],
        ['tax-admin.refunds.index', 'Refunds', 'tax-admin.refunds.*'],
        ['tax-admin.reports', 'Reports', 'tax-admin.reports'],
    ] as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs($also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
