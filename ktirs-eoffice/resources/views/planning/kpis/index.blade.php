<x-app-layout title="Key performance indicators">
    <x-slot name="header">Key performance indicators</x-slot>
    @include('planning.nav')

    @if($mine->isNotEmpty())
        <section class="card mb-4">
            <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Readings to record</h2><span class="text-xs text-gray-500">{{ $mineCount }} in all</span></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach($mine as $r)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                        <a href="{{ route('planning.kpis.show', $r['kpi']) }}" class="text-brand-700 hover:underline"><span class="font-mono text-xs">{{ $r['kpi']->code }}</span> {{ $r['kpi']->name }} — {{ $r['label'] }}</a>
                        <span @class(['text-xs', 'font-medium text-red-700' => $r['late'], 'text-gray-500' => ! $r['late']])>{{ $r['late'] ? 'Was due' : 'Due' }} {{ $r['due']->format('j M Y') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach(['good' => 'On or above target', 'warn' => 'Close to target', 'bad' => 'Below target', 'none' => 'No reading yet'] as $t => $l)
            <a href="{{ request()->fullUrlWithQuery(['tone' => ($filters['tone'] ?? null) === $t ? null : $t]) }}" @class(['card card-body block', 'ring-2 ring-brand-600' => ($filters['tone'] ?? null) === $t])>
                <span class="badge {{ \App\Models\PlanningKpi::toneClasses($t) }}">{{ $l }}</span>
                <div class="mt-1 text-2xl font-semibold">{{ $counts[$t] ?? 0 }}</div>
            </a>
        @endforeach
    </div>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div><label for="category" class="form-label">Area</label>
            <select id="category" name="category" class="form-input" data-autosubmit><option value="">All</option>
                @foreach(\App\Models\PlanningKpi::CATEGORIES as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2"><label for="directorate" class="form-label">Unit</label>
            <select id="directorate" name="directorate" class="form-input" data-autosubmit><option value="">All units</option>
                @foreach($units as $u)<option value="{{ $u->id }}" @selected((int) ($filters['directorate'] ?? 0) === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div><label for="show" class="form-label">Show</label>
            <select id="show" name="show" class="form-input" data-autosubmit>
                <option value="active" @selected($filters['show'] === 'active')>In use</option><option value="inactive" @selected($filters['show'] === 'inactive')>Retired</option><option value="all" @selected($filters['show'] === 'all')>All</option></select></div>
        @if(! empty($filters['tone']))<input type="hidden" name="tone" value="{{ $filters['tone'] }}">@endif
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($officer)<a href="{{ route('planning.kpis.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> New indicator</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Indicator</th><th>Unit</th><th>Target</th><th>Latest</th><th>Achieved</th><th>Readings</th></tr></thead>
            <tbody>
            @forelse($rows as $r)
                @php $kpi = $r['kpi']; @endphp
                <tr>
                    <td class="min-w-56"><a href="{{ route('planning.kpis.show', $kpi) }}" class="text-brand-700 hover:underline"><span class="font-mono text-xs">{{ $kpi->code }}</span> {{ $kpi->name }}</a>
                        <div class="text-xs text-gray-500">{{ $kpi->categoryLabel() }} · {{ $kpi->frequencyLabel() }}{{ $kpi->higher_is_better ? '' : ' · lower is better' }}@unless($kpi->is_active) · retired @endunless</div></td>
                    <td class="min-w-40 text-sm">{{ $kpi->directorate?->name ?? 'Service-wide' }}<div class="text-xs text-gray-500">{{ $kpi->answerable()?->name }}</div></td>
                    <td class="whitespace-nowrap">{{ $kpi->format($kpi->target) }}</td>
                    <td class="whitespace-nowrap">{{ $r['last'] ? $kpi->format($r['last']->actual) : '—' }}@if($r['last'])<div class="text-xs text-gray-500">{{ $kpi->periodLabel($r['last']->period) }}</div>@endif</td>
                    <td><span class="badge {{ \App\Models\PlanningKpi::toneClasses($r['tone']) }}">{{ $r['achieved'] !== null ? $r['achieved'].'%' : 'None yet' }}</span></td>
                    <td class="whitespace-nowrap text-sm">@if(count($r['missing']))<span class="font-medium text-red-700">{{ count($r['missing']) }} not in</span>@else<span class="text-gray-500">Up to date</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No indicators here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
</x-app-layout>
