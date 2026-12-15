@php $u = auth()->user(); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Revenue">
    @foreach(array_filter([
        ['revenue.index', 'Monthly returns', true, 'revenue.returns.*'],
        ['revenue.targets.index', 'Targets', true, 'revenue.targets.*'],
        ['revenue.collections.index', 'Receipts', true, 'revenue.collections.*'],
        ['revenue.bank.index', 'Bank reconciliation', \App\Support\RevenueAccess::centreIds($u) === null, 'revenue.bank.*'],
        ['revenue.remittances.index', 'State account', \App\Support\RemittanceAccess::seesAll($u), 'revenue.remittances.*'],
        ['revenue.reports', 'Reports', true, 'revenue.reports'],
        ['revenue.setup', 'Tax heads and offices', $u->canManageRevenue(), 'revenue.setup*'],
    ], fn ($t) => $t[2]) as [$route, $label, $show, $also])
        @php $on = request()->routeIs($route) || request()->routeIs($also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
