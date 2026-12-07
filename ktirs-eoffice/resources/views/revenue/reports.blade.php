<x-app-layout :title="$result['title']">
    <x-slot name="header">{{ $result['title'] }}</x-slot>
    @include('revenue.partials.nav')

    <nav class="mb-4 flex flex-wrap gap-1 text-sm" aria-label="Revenue reports">
        @foreach($reports as $k => [$t])
            <a href="{{ route('revenue.reports', array_filter(['report' => $k] + $filters)) }}"
               @class(['rounded-full border px-3 py-1', 'border-brand-700 bg-brand-700 text-white' => $k === $key, 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => $k !== $key]) @if($k === $key) aria-current="page" @endif>{{ $t }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-6">
        <div><label for="year" class="form-label">Year</label>
            <select id="year" name="year" class="form-input">@foreach(range(now()->year, now()->year - 5) as $y)<option value="{{ $y }}" @selected($y === $filters['year'])>{{ $y }}</option>@endforeach</select></div>
        @if($key !== 'trend')
            @if($key !== 'status')
                <div><label for="from" class="form-label">From month</label>
                    <select id="from" name="from" class="form-input">@foreach(range(1, 12) as $m)<option value="{{ $m }}" @selected($m === $filters['from'])>{{ \Carbon\Carbon::create(2000, $m, 1)->format('F') }}</option>@endforeach</select></div>
            @endif
            <div><label for="to" class="form-label">{{ $key === 'status' ? 'Month' : 'To month' }}</label>
                <select id="to" name="to" class="form-input">@foreach(range(1, 12) as $m)<option value="{{ $m }}" @selected($m === $filters['to'])>{{ \Carbon\Carbon::create(2000, $m, 1)->format('F') }}</option>@endforeach</select></div>
        @endif
        @if(in_array($key, ['heads', 'trend', 'receipts', 'mda', 'reconciliation'], true))
            <div><label for="centre" class="form-label">Office</label>
                <select id="centre" name="centre" class="form-input"><option value="">All offices</option>@foreach($centres as $c)<option value="{{ $c->id }}" @selected($filters['centre'] === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        @endif
        @if(! in_array($key, ['status', 'receipts', 'mda', 'reconciliation'], true))
            <div><label for="basis" class="form-label">Count</label>
                <select id="basis" name="basis" class="form-input"><option value="accepted" @selected($filters['basis'] === 'accepted')>Accepted returns</option><option value="received" @selected($filters['basis'] === 'received')>All returns received</option></select></div>
        @endif
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-primary">Show</button>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Excel (CSV)</a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="btn-secondary">PDF</a>
        </div>
    </form>

    <p class="mb-4 text-sm text-gray-600">{{ $result['intro'] }} <span class="font-medium text-gray-800">{{ $subtitle }}.</span></p>
    @include('reports.partials.tables', ['tables' => $result['tables']])
</x-app-layout>
