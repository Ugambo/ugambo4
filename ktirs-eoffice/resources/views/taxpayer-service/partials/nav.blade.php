<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Taxpayer service">
    @foreach([
        ['taxpayer-service.cases.index', 'Service desk', 'taxpayer-service.cases.*'],
        ['taxpayer-service.registrations.index', 'Registration (TMS)', 'taxpayer-service.registrations.*'],
        ['taxpayer-service.outreach.index', 'Outreach', 'taxpayer-service.outreach.*'],
        ['taxpayer-service.reports', 'Reports', 'taxpayer-service.reports'],
    ] as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs($also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
