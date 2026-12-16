<x-app-layout title="Maintenance">
    <x-slot name="header">{{ $module === 'ict' ? 'ICT equipment maintenance' : 'Fixed asset maintenance' }}</x-slot>
    @include($module === 'ict' ? 'ict.partials.nav' : 'procurement.partials.nav')
    @php $show = $module === 'ict' ? 'ict.assets.show' : 'procurement.assets.show'; @endphp

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <div class="card-header flex items-center justify-between"><h2 class="font-semibold">Due for service</h2><span class="text-xs text-gray-500">Late, or due within {{ $notice }} days</span></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Asset</th><th>Where</th><th>Every</th><th>Due</th></tr></thead>
                    <tbody>
                    @forelse($due as $a)
                        <tr>
                            <td><a href="{{ route($show, $a) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $a->tag }}</a>
                                <div>{{ $module === 'ict' ? trim($a->make.' '.$a->model) : $a->name }}</div></td>
                            <td>{{ $a->whereabouts() ?: '—' }}</td>
                            <td>{{ $a->service_interval_months ? $a->service_interval_months.' mo.' : '—' }}</td>
                            <td @class(['whitespace-nowrap', 'font-semibold text-red-700' => $a->isServiceLate()])>{{ $a->next_service_on->format('j M Y') }}@if($a->isServiceLate())<div class="text-xs">late</div>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-gray-500">Nothing due.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <aside class="space-y-4">
            <form method="GET" class="card card-body flex items-end gap-2 text-sm">
                <label class="flex-1"><span class="form-label">Year</span>
                    <select name="year" class="form-input" data-autosubmit>@for($y = now()->year; $y >= now()->year - 5; $y--)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endfor</select></label>
                <noscript><button class="btn-secondary btn-sm">Show</button></noscript>
            </form>
            <section class="card card-body text-sm">
                <p class="font-semibold">Work done in {{ $year }}</p>
                <dl class="mt-2 space-y-1">
                    @foreach(\App\Models\AssetMaintenance::KINDS as $k => $label)
                        <div class="flex justify-between"><dt class="text-gray-600">{{ $label }}</dt><dd>{{ $byKind[$k]['count'] ?? 0 }} · ₦{{ number_format($byKind[$k]['cost'] ?? 0, 2) }}</dd></div>
                    @endforeach
                    <div class="flex justify-between border-t border-gray-100 pt-1 font-semibold"><dt>Total</dt><dd>₦{{ number_format($total, 2) }}</dd></div>
                </dl>
            </section>
        </aside>
    </div>

    <section class="card mt-6">
        <div class="card-header"><h2 class="font-semibold">Maintenance log, {{ $year }}</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Date</th><th>Asset</th><th>Work</th><th>Done by</th><th class="text-right">Cost</th></tr></thead>
                <tbody>
                @forelse($log as $m)
                    <tr>
                        <td class="whitespace-nowrap">{{ $m->done_on->format('j M Y') }}</td>
                        <td>@if($m->maintainable)<a href="{{ route($show, $m->maintainable) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $m->maintainable->tag }}</a>@endif</td>
                        <td><span class="font-medium">{{ $m->kindLabel() }}</span><div class="line-clamp-2 text-gray-600">{{ $m->description }}</div></td>
                        <td>{{ $m->done_by ?? '—' }}</td>
                        <td class="text-right">{{ $m->cost !== null ? '₦'.number_format((float) $m->cost, 2) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-gray-500">No maintenance recorded in {{ $year }}.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-app-layout>
