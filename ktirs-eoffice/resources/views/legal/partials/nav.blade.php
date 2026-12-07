@php $me = auth()->user(); $legal = $me->isLegalOfficer(); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Legal">
    @foreach(array_filter([
        ['legal.advice.index', $legal ? 'Requests for advice' : 'Ask Legal', 'legal.advice.*'],
        $me->canSeeLegalMatters() ? ['legal.matters.index', 'Matters', 'legal.matters.*'] : null,
        $legal ? ['legal.referrals', 'Referrals from Tax Audit', 'legal.referrals'] : null,
        \App\Support\LegalAccess::seesAgreements($me) ? ['legal.agreements.index', 'Agreements', 'legal.agreements.*'] : null,
        \App\Support\LegalAccess::seesUnitAdvice($me) ? ['legal.reports', $me->canSeeAllLegal() ? 'Diary and reports' : 'Report', 'legal.reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs($route) || request()->routeIs(...(array) $also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
