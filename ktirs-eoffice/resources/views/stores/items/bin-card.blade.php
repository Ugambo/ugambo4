<x-app-layout :title="'Bin card '.$item->code">
    <x-slot name="header">Bin card</x-slot>
    @include('stores.partials.nav')

    <p class="mb-2 text-sm"><a href="{{ route('stores.items.show', $item) }}" class="text-brand-700 hover:underline">{{ $item->code }} {{ $item->name }}</a></p>
    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-6">
        <div class="col-span-2 lg:col-span-1">
            <label for="store" class="form-label">Store</label>
            <select id="store" name="store" class="form-input">@foreach($stores as $s)<option value="{{ $s->id }}" @selected($store?->id === $s->id)>{{ $s->name }}</option>@endforeach</select>
        </div>
        <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="form-input"></div>
        <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="form-input"></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-primary">Show</button>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Excel (CSV)</a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="btn-secondary">PDF</a>
        </div>
    </form>
    <p class="mb-4 text-sm text-gray-600">{{ $result['intro'] }} <span class="font-medium text-gray-800">{{ $subtitle }}.</span></p>
    @include('reports.partials.tables', ['tables' => $result['tables']])
</x-app-layout>
