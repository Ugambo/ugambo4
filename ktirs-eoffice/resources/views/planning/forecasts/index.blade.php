<x-app-layout title="Revenue forecasts">
    <x-slot name="header">Revenue forecasts</x-slot>
    @include('planning.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Forecast</th><th>Year</th><th class="text-right">Expected</th><th class="text-right">Range</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($forecasts as $f)
                    @php $t = $f->totals(); @endphp
                    <tr>
                        <td class="min-w-56"><a href="{{ route('planning.forecasts.show', $f) }}" class="text-brand-700 hover:underline">{{ $f->title }}</a><div class="font-mono text-xs text-gray-500">{{ $f->number }} · {{ $f->preparer?->name }}</div></td>
                        <td>{{ $f->year }}</td>
                        <td class="whitespace-nowrap text-right font-medium">₦{{ number_format($t['expected']) }}</td>
                        <td class="whitespace-nowrap text-right text-xs text-gray-500">₦{{ number_format($t['low']) }} – ₦{{ number_format($t['high']) }}</td>
                        <td><span class="badge {{ $f->statusClasses() }}">{{ $f->statusLabel() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-500">No forecasts yet.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="px-4 py-3">{{ $forecasts->links() }}</div>
        </section>

        @if($officer)
            <form method="POST" action="{{ route('planning.forecasts.store') }}" class="card card-body order-first min-w-0 space-y-3 text-sm lg:order-none">@csrf
                <p class="font-semibold">Start a forecast</p>
                <div class="grid grid-cols-2 gap-3">
                    <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" min="2000" max="{{ now()->year + 5 }}" required value="{{ old('year', $nextYear) }}" class="form-input">
                        @error('year')<p class="form-error">{{ $message }}</p>@enderror</div>
                    <div><label for="growth" class="form-label">Growth on last year (%)</label><input id="growth" name="growth" type="number" step="0.1" min="-90" max="500" value="{{ old('growth', 10) }}" class="form-input"></div>
                </div>
                <div><label for="title" class="form-label">Title</label><input id="title" name="title" required maxlength="200" value="{{ old('title', 'Revenue forecast '.$nextYear) }}" class="form-input">
                    @error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="method" class="form-label">Method</label>
                    <select id="method" name="method" class="form-input">@foreach(\App\Models\RevenueForecast::METHODS as $v => $l)<option value="{{ $v }}" @selected(old('method', 'growth') === $v)>{{ $l }}</option>@endforeach</select></div>
                <div><label for="assumptions" class="form-label">Assumptions</label>
                    <textarea id="assumptions" name="assumptions" rows="3" required maxlength="5000" class="form-input" placeholder="Economic outlook, new revenue measures, enforcement plans…">{{ old('assumptions') }}</textarea>
                    @error('assumptions')<p class="form-error">{{ $message }}</p>@enderror</div>
                <button class="btn-primary btn-sm">Start</button>
                <p class="text-xs text-gray-500">Each tax head starts from last year's collections in the accepted office returns, with the growth added. The low and high cases are {{ \App\Models\Setting::get('planning_forecast_spread', 10) }}% either side. Change any figure before sending it.</p>
            </form>
        @endif
    </div>
</x-app-layout>
