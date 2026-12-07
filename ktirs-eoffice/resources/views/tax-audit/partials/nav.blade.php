@php $seesAll = \App\Support\TaxAuditAccess::seesAll(auth()->user()); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Tax audit">
    @foreach(array_filter([
        ['tax-audit.cases.index', 'Audit cases', 'tax-audit.cases.*'],
        $seesAll ? ['tax-audit.plans.index', 'Audit plans', 'tax-audit.plans.*'] : null,
        ['tax-audit.enforcement.index', 'Enforcement', 'tax-audit.enforcement.*'],
        $seesAll ? ['tax-audit.employers.index', 'Employers\' returns', 'tax-audit.employers.*'] : null,
        $seesAll ? ['tax-audit.reports', 'Reports', 'tax-audit.reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs($also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
