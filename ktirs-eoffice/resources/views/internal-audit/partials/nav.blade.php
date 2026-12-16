@php $me = auth()->user(); $iaAll = \App\Support\InternalAuditAccess::seesAll($me); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Internal audit">
    @foreach(array_filter([
        $iaAll ? ['internal-audit.programmes.index', 'Programme', 'internal-audit.programmes.*'] : null,
        ['internal-audit.engagements.index', 'Audits', 'internal-audit.engagements.*'],
        ['internal-audit.queries.index', 'Queries', 'internal-audit.queries.*'],
        ['internal-audit.findings.index', 'Findings', 'internal-audit.findings.*'],
        ['internal-audit.risks.index', 'Risk register', 'internal-audit.risks.*'],
        $iaAll ? ['internal-audit.vouchers.index', 'Voucher checks', 'internal-audit.vouchers.*'] : null,
        $iaAll || \App\Support\InternalAuditAccess::unitIds($me) !== [] ? ['internal-audit.reports', 'Reports', 'internal-audit.reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs(...(array) $also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
