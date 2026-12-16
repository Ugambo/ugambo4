<x-app-layout :title="$kpi->code">
    <x-slot name="header">{{ $kpi->name }}</x-slot>
    @include('planning.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $kpi->code }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $kpi->categoryLabel() }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $kpi->frequencyLabel() }}</span>
        @unless($kpi->is_active)<span class="badge bg-gray-200 text-gray-600">Retired</span>@endunless
        @if(count($missing))<span class="badge bg-red-100 text-red-800">{{ count($missing) }} {{ \Illuminate\Support\Str::plural('reading', count($missing)) }} not in</span>@endif
        @if($officer)<a href="{{ route('planning.kpis.edit', $kpi) }}" class="btn-secondary btn-sm ml-auto">Change</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-3">
                    <div><dt class="text-gray-500">Target</dt><dd class="text-lg font-semibold">{{ $kpi->format($kpi->target) }}</dd></div>
                    <div><dt class="text-gray-500">Baseline</dt><dd>{{ $kpi->format($kpi->baseline) }}</dd></div>
                    <div><dt class="text-gray-500">Better when</dt><dd>{{ $kpi->higher_is_better ? 'higher' : 'lower' }}</dd></div>
                    <div><dt class="text-gray-500">Unit</dt><dd>{{ $kpi->directorate?->name ?? 'Service-wide' }}</dd></div>
                    <div><dt class="text-gray-500">Recorded by</dt><dd>{{ $answerable?->name ?? 'Planning, Research & Statistics' }}</dd></div>
                    <div><dt class="text-gray-500">Read from</dt><dd>{{ $kpi->starts_on?->format('j M Y') }}</dd></div>
                    @if($kpi->description)<div class="sm:col-span-3"><dt class="text-gray-500">How it is worked out</dt><dd class="whitespace-pre-line">{{ $kpi->description }}</dd></div>@endif
                </dl>
            </section>

            @if($chart->isNotEmpty())
                @php $top = max((float) $chart->max('actual'), (float) $chart->max('target'), 1); @endphp
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Last {{ $chart->count() }} {{ \Illuminate\Support\Str::plural('reading', $chart->count()) }}</h2></div>
                    <div class="card-body">
                        <div class="flex h-40 items-end gap-2" role="img" aria-label="Readings against target">
                            @foreach($chart as $r)
                                @php $tone = \App\Models\PlanningKpi::tone($kpi->achievement((float) $r->actual, (float) $r->target)); @endphp
                                <div class="relative flex h-full min-w-0 flex-1 flex-col justify-end" title="{{ $kpi->periodLabel($r->period) }}: {{ $kpi->format($r->actual) }} against {{ $kpi->format($r->target) }}">
                                    <div class="absolute inset-x-0 border-t-2 border-dashed border-gray-400" style="bottom: {{ round((float) $r->target / $top * 100, 1) }}%"></div>
                                    <div @class(['rounded-t', 'bg-green-500' => $tone === 'good', 'bg-gold-500' => $tone === 'warn', 'bg-red-500' => $tone === 'bad', 'bg-gray-300' => $tone === 'none']) style="height: {{ max(2, round((float) $r->actual / $top * 100, 1)) }}%"></div>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-1 flex gap-2 text-center text-[10px] text-gray-500">@foreach($chart as $r)<div class="min-w-0 flex-1 truncate">{{ $kpi->periodLabel($r->period) }}</div>@endforeach</div>
                        <p class="mt-2 text-xs text-gray-500">The dashed line is the target for each period.</p>
                    </div>
                </section>
            @endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Readings</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Period</th><th>Figure</th><th>Target</th><th>Achieved</th><th>Recorded</th></tr></thead>
                    <tbody>
                    @forelse($periods as [$key, $end, $label])
                        @php $r = $have[$key] ?? null; $due = \App\Models\PlanningKpi::dueOn($end); @endphp
                        @if($r)
                            @php $a = $kpi->achievement((float) $r->actual, (float) $r->target); @endphp
                            <tr><td class="whitespace-nowrap">{{ $label }}</td><td class="whitespace-nowrap font-medium">{{ $kpi->format($r->actual) }}</td><td class="whitespace-nowrap">{{ $kpi->format($r->target) }}</td>
                                <td><span class="badge {{ \App\Models\PlanningKpi::toneClasses(\App\Models\PlanningKpi::tone($a)) }}">{{ $a !== null ? $a.'%' : '—' }}</span></td>
                                <td class="min-w-40 text-xs text-gray-500">{{ $r->recorder?->name }}, {{ $r->updated_at->format('j M Y') }}@if($r->note)<div class="text-gray-700">{{ $r->note }}</div>@endif</td></tr>
                        @else
                            <tr><td class="whitespace-nowrap">{{ $label }}</td><td colspan="3" @class(['text-sm', 'font-medium text-red-700' => $due->lt($today), 'text-gray-500' => ! $due->lt($today)])>Not in — {{ $due->lt($today) ? 'was due' : 'due' }} {{ $due->format('j M Y') }}</td><td></td></tr>
                        @endif
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-500">No period has ended yet.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($canRecord && count($periods))
                <form method="POST" action="{{ route('planning.kpis.record', $kpi) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Record a reading</p>
                    <label for="period" class="form-label">Period</label>
                    <select id="period" name="period" class="form-input">
                        @foreach($periods as [$key, $end, $label])<option value="{{ $key }}" @selected(old('period', $missing[0][0] ?? null) === $key)>{{ $label }}{{ isset($have[$key]) ? ' (correct it)' : '' }}</option>@endforeach
                    </select>
                    @error('period')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="actual" class="form-label">Figure ({{ \App\Models\PlanningKpi::MEASURES[$kpi->measure] ?? '' }})</label>
                    <input id="actual" name="actual" type="number" step="0.01" min="0" required value="{{ old('actual') }}" class="form-input">
                    @error('actual')<p class="form-error">{{ $message }}</p>@enderror
                    <textarea name="note" rows="2" maxlength="1000" aria-label="Note" placeholder="What explains it (optional)" class="form-input">{{ old('note') }}</textarea>
                    <button class="btn-primary btn-sm">Record</button>
                    <p class="text-xs text-gray-500">Each reading is due {{ \App\Models\Setting::get('planning_kpi_report_days', 10) }} days after its period ends.</p>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
