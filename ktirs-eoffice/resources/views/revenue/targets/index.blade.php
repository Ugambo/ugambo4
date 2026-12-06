@php $n = fn ($a) => \App\Http\Controllers\Revenue\ReturnController::naira($a); @endphp
<x-app-layout title="Revenue targets">
    <x-slot name="header">Revenue targets</x-slot>
    @include('revenue.partials.nav')

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div><label for="year" class="form-label">Year</label>
            <select id="year" name="year" class="form-input">@foreach(range(now()->year + 1, now()->year - 4) as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach</select></div>
        <div><label for="centre" class="form-label">Office</label>
            <select id="centre" name="centre" class="form-input"><option value="">All offices (annual totals)</option>@foreach($centres as $c)<option value="{{ $c->id }}" @selected($centre?->id === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <button class="btn-secondary">Show</button>
        @if($canEdit)<a href="{{ route('revenue.targets.import') }}" class="btn-secondary">Import from Excel (CSV)</a>@endif
    </form>

    @if(! $centre)
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>Office</th><th class="text-right">Target for {{ $year }}</th><th class="text-right">Per month (average)</th><th></th></tr></thead>
                <tbody>
                @foreach($centres as $c)
                    <tr><td class="font-medium">{{ $c->name }}</td><td class="text-right">{{ isset($annual[$c->id]) ? $n($annual[$c->id]) : '—' }}</td>
                        <td class="text-right text-gray-600">{{ isset($annual[$c->id]) ? $n($annual[$c->id] / 12) : '—' }}</td>
                        <td class="text-right"><a href="{{ route('revenue.targets.index', ['centre' => $c->id, 'year' => $year]) }}" class="text-brand-700 hover:underline">{{ $canEdit ? 'Set' : 'View' }}</a></td></tr>
                @endforeach
                </tbody>
                <tfoot><tr class="font-semibold"><td>Total</td><td class="text-right">{{ $n($annual->sum()) }}</td><td class="text-right">{{ $n($annual->sum() / 12) }}</td><td></td></tr></tfoot>
            </table>
        </div>
    @else
        <form method="POST" action="{{ route('revenue.targets.update') }}" class="card"
              x-data="{ annual: {}, spread(h) { const a = parseFloat(this.annual[h]) || 0; const each = Math.floor(a / 12 * 100) / 100;
                        for (let m = 1; m <= 12; m++) { this.$refs['t' + h + '_' + m].value = m === 12 ? (a - each * 11).toFixed(2) : each.toFixed(2) } } }">
            @csrf @method('PUT')
            <input type="hidden" name="centre" value="{{ $centre->id }}"><input type="hidden" name="year" value="{{ $year }}">
            <div class="card-header"><h3 class="font-semibold">{{ $centre->name }}, {{ $year }}</h3><span class="text-sm text-gray-500">Monthly targets in naira</span></div>
            <div class="relative overflow-x-auto">
                <table class="table text-xs">
                    <thead><tr><th class="sticky left-0 z-10 bg-gray-50">Tax head</th>@foreach(range(1, 12) as $m)<th class="text-right">{{ \Carbon\Carbon::create($year, $m, 1)->format('M') }}</th>@endforeach<th class="text-right">Year</th>
                        @if($canEdit)<th>Spread an annual amount</th>@endif</tr></thead>
                    <tbody>
                    @foreach($heads as $h)
                        @php $row = $grid[$h->id] ?? collect(); @endphp
                        <tr>
                            <td class="sticky left-0 z-10 min-w-[11rem] bg-white font-medium">{{ $h->name }}</td>
                            @foreach(range(1, 12) as $m)
                                <td class="text-right">@if($canEdit)<label class="sr-only" for="t{{ $h->id }}_{{ $m }}">{{ $h->name }}, month {{ $m }}</label>
                                    <input id="t{{ $h->id }}_{{ $m }}" x-ref="t{{ $h->id }}_{{ $m }}" name="amounts[{{ $h->id }}][{{ $m }}]" type="number" step="0.01" min="0" value="{{ isset($row[$m]) ? $row[$m] : '' }}" class="form-input mt-0 w-28 px-2 text-right text-xs">
                                    @else{{ isset($row[$m]) ? number_format($row[$m]) : '—' }}@endif</td>
                            @endforeach
                            <td class="text-right font-medium">{{ $row->sum() ? number_format($row->sum()) : '—' }}</td>
                            @if($canEdit)<td class="whitespace-nowrap"><label class="sr-only" for="annual{{ $h->id }}">Annual {{ $h->name }}</label>
                                <input id="annual{{ $h->id }}" x-model="annual[{{ $h->id }}]" type="number" step="0.01" min="0" placeholder="Annual" class="form-input mt-0 inline-block w-28 px-2 text-xs">
                                <button type="button" class="btn-secondary btn-sm" @click="spread({{ $h->id }})">Spread</button></td>@endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($canEdit)<div class="border-t border-gray-100 px-4 py-3"><button class="btn-primary">Save targets</button>
                <a href="{{ route('revenue.targets.index', ['year' => $year]) }}" class="btn-secondary">All offices</a></div>@endif
        </form>
    @endif
</x-app-layout>
