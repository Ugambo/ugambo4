@php $n = fn ($a) => \App\Http\Controllers\Revenue\ReturnController::naira($a); $pc = fn ($a, $t) => \App\Http\Controllers\Revenue\ReturnController::percent($a, $t); @endphp
<x-app-layout title="Monthly collection returns">
    <x-slot name="header">Monthly collection returns</x-slot>
    @include('revenue.partials.nav')

    @if($waiting->isNotEmpty())
        <section class="card mb-4 border-l-4 border-gold-500">
            <div class="card-header"><h3 class="font-semibold">Waiting for you</h3></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach($waiting as $r)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                        <a href="{{ route('revenue.returns.show', $r) }}" class="font-medium text-brand-700 hover:underline">{{ $r->centre->name }} — {{ $r->periodLabel() }}</a>
                        <span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if($preparable->isNotEmpty())
        <form method="POST" action="{{ route('revenue.returns.store') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
            @csrf
            <div><label for="centre" class="form-label">Prepare the return of</label>
                <select id="centre" name="centre" class="form-input">@foreach($preparable as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
            <div><label for="prepare-period" class="form-label">For</label>
                <select id="prepare-period" name="period" class="form-input">@foreach($months as $v => $l)<option value="{{ $v }}" @selected($v === now()->subMonthNoOverflow()->format('Y-m'))>{{ $l }}</option>@endforeach</select></div>
            <button class="btn-primary">Open the return</button>
        </form>
    @endif

    <form method="GET" class="mb-3 flex flex-wrap items-end gap-2">
        <div><label for="period" class="form-label">Month</label>
            <select id="period" name="period" class="form-input" onchange="this.form.submit()">@foreach($months as $v => $l)<option value="{{ $v }}" @selected($v === $period)>{{ $l }}</option>@endforeach</select></div>
        <noscript><button class="btn-secondary">Show</button></noscript>
        <p class="pb-2 text-sm text-gray-600">Due by {{ $due->format('j F Y') }}.</p>
    </form>

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card p-4"><p class="text-xs text-gray-500">Target for {{ $periodLabel }}</p><p class="text-lg font-bold">{{ $n($totals['target']) }}</p></div>
        <div class="card p-4"><p class="text-xs text-gray-500">Reported (returns received)</p><p class="text-lg font-bold">{{ $n($totals['received']) }}</p><p class="text-xs text-gray-500">{{ $pc($totals['received'], $totals['target']) }} of target</p></div>
        <div class="card p-4"><p class="text-xs text-gray-500">Accepted by Revenue Accounting</p><p class="text-lg font-bold">{{ $n($totals['accepted']) }}</p></div>
        <div class="card p-4"><p class="text-xs text-gray-500">Offices yet to send</p><p @class(['text-lg font-bold', 'text-red-700' => $totals['outstanding'] && now()->gt($due)])>{{ $totals['outstanding'] }}</p></div>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Office</th><th>Status</th><th class="text-right">Target</th><th class="text-right">Collected</th><th class="text-right">Achieved</th><th class="hidden md:table-cell">Sent</th><th></th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                @php $r = $row['return']; @endphp
                <tr>
                    <td class="font-medium">{{ $row['centre']->name }}
                        <span class="block text-xs font-normal text-gray-500">{{ $row['centre']->isAreaOffice() ? 'Controller: '.($row['centre']->unit?->head?->name ?? 'vacant') : 'Director: '.($row['centre']->directorate?->head?->name ?? 'vacant') }}</span></td>
                    <td>
                        @if($r)<span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->shortLabel() }}</span>@else<span class="badge bg-gray-100 text-gray-600">Not started</span>@endif
                        @if($row['late'])<span class="badge bg-red-100 text-red-800">Late</span>@endif
                    </td>
                    <td class="text-right">{{ $row['target'] ? $n($row['target']) : '—' }}</td>
                    <td class="text-right">{{ $r ? $n($r->total_collected) : '—' }}</td>
                    <td class="text-right">{{ $r ? $pc((float) $r->total_collected, $row['target']) : '—' }}</td>
                    <td class="hidden md:table-cell text-gray-600">{{ $r?->submitted_at?->format('j M Y') ?? '—' }}@if($r && $r->submitted_at && $r->daysLate())<span class="text-red-700"> ({{ $r->daysLate() }} d late)</span>@endif</td>
                    <td class="text-right">@if($r)<a href="{{ route('revenue.returns.show', $r) }}" class="text-brand-700 hover:underline">Open</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No revenue offices in your view.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-app-layout>
