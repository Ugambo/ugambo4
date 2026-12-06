<x-app-layout :title="$result['title']">
    <x-slot name="header">{{ $result['title'] }}</x-slot>
    @include('finance.partials.nav')

    <nav class="mb-4 flex flex-wrap gap-1 text-sm" aria-label="Finance reports">
        @foreach($reports as $k => [$t])
            <a href="{{ route('finance.reports', array_filter(['report' => $k] + $filters)) }}"
               @class(['rounded-full border px-3 py-1', 'border-brand-700 bg-brand-700 text-white' => $k === $key, 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => $k !== $key]) @if($k === $key) aria-current="page" @endif>{{ $t }}</a>
        @endforeach
    </nav>

    @php $dated = in_array($key, ['payments', 'deductions'], true); @endphp
    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-6">
        @if($dated)
            <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="form-input"></div>
            <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="form-input"></div>
        @elseif($key !== 'outstanding')
            <div><label for="year" class="form-label">Year</label>
                <select id="year" name="year" class="form-input">@foreach(range(now()->year + 1, now()->year - 5) as $y)<option value="{{ $y }}" @selected($y === $filters['year'])>{{ $y }}</option>@endforeach</select></div>
        @endif
        <div class="col-span-2 lg:col-span-1"><label for="department" class="form-label">Department</label>
            <select id="department" name="department" class="form-input"><option value="">All</option>
                @foreach($departments as $v => $l)<option value="{{ $v }}" @selected((string) $filters['department'] === (string) $v)>{{ $l }}</option>@endforeach</select></div>
        @if(in_array($key, ['budget', 'departments', 'monthly', 'outstanding', 'payments'], true))
            <div><label for="category" class="form-label">Category</label>
                <select id="category" name="category" class="form-input"><option value="">All</option>@foreach($categories as $v => $l)<option value="{{ $v }}" @selected($filters['category'] === $v)>{{ $l }}</option>@endforeach</select></div>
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
