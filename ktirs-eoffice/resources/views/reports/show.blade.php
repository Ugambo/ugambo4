<x-app-layout :title="$result['title']">
    <x-slot name="header">{{ $result['title'] }}</x-slot>

    <nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Reports">
        @foreach($reports as $k => [$t])
            <a href="{{ route('reports.show', array_filter(['report' => $k, 'from' => $filters['from'], 'to' => $filters['to'], 'directorate' => $filters['directorate'] ?? null, 'type' => $filters['type'] ?? null])) }}"
               @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $k === $key, 'text-gray-600 hover:text-gray-900' => $k !== $key]) @if($k === $key) aria-current="page" @endif>{{ $t }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-6">
        @if($key !== 'overdue')
            <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="form-input"></div>
            <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="form-input"></div>
        @endif
        <div>
            <label for="directorate" class="form-label">Directorate</label>
            <select id="directorate" name="directorate" class="form-input">
                <option value="">{{ $coversAll ? 'All directorates' : 'All I cover' }}</option>
                @foreach($directorates as $v => $l)<option value="{{ $v }}" @selected(($filters['directorate'] ?? '') === (string) $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="type" class="form-label">Kind</label>
            <select id="type" name="type" class="form-input">
                <option value="">All kinds</option>
                @foreach($types as $v => $l)<option value="{{ $v }}" @selected(($filters['type'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-primary">Show</button>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Excel (CSV)</a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="btn-secondary">PDF</a>
        </div>
    </form>

    <p class="mb-4 text-sm text-gray-600">{{ $result['intro'] }} <span class="font-medium text-gray-800">{{ $subtitle }}.</span></p>

    @foreach($result['tables'] as $table)
        <section class="card mb-5">
            <div class="card-header"><h2 class="font-semibold">{{ $table['title'] }}</h2></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr>@foreach($table['columns'] as [$label, $align])<th @class(['text-right' => $align === 'right'])>{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                    @forelse($table['rows'] as $row)
                        <tr>
                            @foreach($row as $i => $cell)
                                <td @class(['text-right tabular-nums' => ($table['columns'][$i][1] ?? 'left') === 'right', 'whitespace-nowrap' => $i === 0])>
                                    @if(is_array($cell))<a href="{{ $cell['url'] }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $cell['text'] }}</a>@else{{ $cell }}@endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($table['columns']) }}" class="py-6 text-center text-gray-500">Nothing in this period.</td></tr>
                    @endforelse
                    </tbody>
                    @if(! empty($table['foot']))
                        <tfoot><tr class="border-t-2 border-gray-300 font-semibold">@foreach($table['foot'] as $i => $cell)<td @class(['text-right tabular-nums' => ($table['columns'][$i][1] ?? 'left') === 'right'])>{{ $cell }}</td>@endforeach</tr></tfoot>
                    @endif
                </table>
            </div>
            @if(! empty($table['note']))<p class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">{{ $table['note'] }}</p>@endif
        </section>
    @endforeach
</x-app-layout>
