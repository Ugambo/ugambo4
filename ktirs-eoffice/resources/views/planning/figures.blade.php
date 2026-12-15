<x-app-layout title="Figures for the Executive Chairman">
    <x-slot name="header">Figures for the Executive Chairman</x-slot>
    @include('planning.nav')

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
        <div><label for="month" class="form-label">Month</label><input id="month" name="month" type="month" value="{{ $month }}" max="{{ today()->format('Y-m') }}" class="form-input w-auto"></div>
        <button class="btn-primary">Show</button>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="btn-secondary">PDF</a>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Excel (CSV)</a>
        <p class="ml-auto text-xs text-gray-500">{{ $subtitle }}</p>
    </form>

    <h2 class="mb-2 text-lg font-semibold">{{ $result['title'] }}</h2>
    <p class="mb-4 text-sm text-gray-600">{{ $result['intro'] }}</p>

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach($result['tiles'] as $t)
            <div @class(['card card-body border-l-4', 'border-brand-600' => $t['tone'] === 'good', 'border-gold-500' => $t['tone'] === 'warn', 'border-red-600' => $t['tone'] === 'bad', 'border-gray-300' => $t['tone'] === 'neutral'])>
                <p class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ $t['label'] }}</p>
                <p class="mt-1 text-xl font-semibold tabular-nums">{{ $t['value'] }}</p>
                <p class="mt-1 text-xs text-gray-600">{{ $t['sub'] }}</p>
            </div>
        @endforeach
    </div>

    <section class="card mb-6">
        <div class="card-header"><h2 class="font-semibold">Office work waiting today</h2></div>
        <ul class="grid grid-cols-1 divide-y divide-gray-100 text-sm sm:grid-cols-2 sm:divide-y-0">
            @foreach($result['work'] as $w)
                <li class="flex items-baseline justify-between gap-3 px-4 py-2 sm:border-b sm:border-gray-100">
                    <span>{{ $w['label'] }}@if($w['note'])<span class="block text-xs text-gray-500">{{ $w['note'] }}</span>@endif</span>
                    <span @class(['font-semibold tabular-nums', 'text-red-700' => $w['value'] > 0 && (str_contains($w['label'], 'overdue') || str_contains($w['label'], 'past'))])>{{ number_format($w['value']) }}</span>
                </li>
            @endforeach
        </ul>
    </section>

    @include('reports.partials.tables', ['tables' => array_slice($result['tables'], 0, -1)])
</x-app-layout>
