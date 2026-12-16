@php
    $me = auth()->user();
    $reportsOk = \App\Http\Controllers\Hr\HrCareerReportController::allowed($me) !== [];
    $tabs = array_filter([
        ['hr.appraisals.index', 'Appraisal', 'hr.appraisals.*', []],
        \App\Support\AppraisalAccess::seesPromotions($me) ? ['hr.promotions.index', 'Promotions', 'hr.promotions.*', []] : null,
        \App\Support\ConfirmationAccess::seesMenu($me) ? ['hr.confirmations.index', 'Confirmation', 'hr.confirmations.*', []] : null,
        ['hr.id-cards.index', 'ID cards', 'hr.id-cards.*', []],
        $reportsOk ? ['hr.career-reports', 'Reports', 'hr.career-reports', []] : null,
    ]);
@endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Appraisal, promotion and ID cards">
    @foreach($tabs as [$route, $label, $also, $params])
        @php $on = request()->routeIs($route) || request()->routeIs($also); @endphp
        <a href="{{ route($route, $params) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
