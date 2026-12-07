<x-app-layout :title="$result['title']">
    <x-slot name="header">{{ $result['title'] }}</x-slot>
    @include('taxpayer-service.partials.nav')

    <nav class="mb-4 flex flex-wrap gap-1 text-sm" aria-label="Taxpayer service reports">
        @foreach($reports as $k => [$t])
            <a href="{{ route('taxpayer-service.reports', array_filter(['report' => $k, 'office' => $filters['office']])) }}"
               @class(['rounded-full border px-3 py-1', 'border-brand-700 bg-brand-700 text-white' => $k === $key, 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => $k !== $key]) @if($k === $key) aria-current="page" @endif>{{ $t }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="form-input"></div>
        <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="form-input"></div>
        <div class="col-span-2 lg:col-span-1"><label for="office" class="form-label">Office</label>
            <select id="office" name="office" class="form-input"><option value="">All</option>
                @if($seesHq)<option value="hq" @selected($filters['office'] === 'hq')>Taxpayer Service (HQ)</option>@endif
                @foreach($offices as $o)<option value="{{ $o->id }}" @selected((string) $filters['office'] === (string) $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-primary">Show</button>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Excel (CSV)</a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="btn-secondary">PDF</a>
        </div>
    </form>

    <p class="mb-4 text-sm text-gray-600">{{ $result['intro'] }} <span class="font-medium text-gray-800">{{ $subtitle }}.</span></p>
    @include('reports.partials.tables', ['tables' => $result['tables']])
</x-app-layout>
