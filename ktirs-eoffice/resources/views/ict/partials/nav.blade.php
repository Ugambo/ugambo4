@php $me = auth()->user(); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="ICT">
    @foreach(array_filter([
        ['ict.tickets.index', $me->isIctOfficer() ? 'Help desk' : 'My ICT requests', 'ict.tickets.*'],
        ['ict.assets.mine', 'My equipment', 'ict.assets.mine'],
        $me->canSeeIctRegister() ? ['ict.assets.index', 'Asset register', ['ict.assets.show', 'ict.assets.create', 'ict.assets.edit']] : null,
        $me->canSeeIctRegister() ? ['ict.maintenance', 'Maintenance', 'ict.maintenance'] : null,
        $me->canSeeAllIct() ? ['ict.licences.index', 'Licences', 'ict.licences.*'] : null,
        $me->canSeeIctRegister() ? ['ict.reports', 'Reports', 'ict.reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs(...(array) $also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
