<x-app-layout :title="$result['title']">
    <x-slot name="header">{{ $result['title'] }}</x-slot>
    @include($key === 'discipline' ? 'hr.discipline.nav' : 'hr.training.nav')

    <nav class="mb-4 flex flex-wrap gap-1 text-sm" aria-label="Discipline and training reports">
        @foreach($reports as $k => [$t])
            <a href="{{ route('hr.cases-reports', ['report' => $k]) }}"
               @class(['rounded-full border px-3 py-1', 'border-brand-700 bg-brand-700 text-white' => $k === $key, 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => $k !== $key]) @if($k === $key) aria-current="page" @endif>{{ $t }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        @if($byYear)
            <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" min="2020" max="2100" value="{{ $filters['year'] }}" class="form-input"></div>
        @elseif($dated)
            <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="form-input"></div>
            <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="form-input"></div>
        @endif
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            @if($byYear || $dated)<button class="btn-primary">Show</button>@endif
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Excel (CSV)</a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="btn-secondary">PDF</a>
        </div>
    </form>

    <p class="mb-4 text-sm text-gray-600">{{ $result['intro'] }} <span class="font-medium text-gray-800">{{ $subtitle }}.</span></p>
    @include('reports.partials.tables', ['tables' => $result['tables']])
</x-app-layout>
