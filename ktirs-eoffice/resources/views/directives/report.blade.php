<x-app-layout title="Directives and tasks report">
    <x-slot name="header">Directives and tasks: how officers are doing</x-slot>
    @include('directives.nav')

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
        <div><label for="from" class="form-label">Given from</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}" class="form-input"></div>
        <div><label for="to" class="form-label">to</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}" class="form-input"></div>
        <div><label for="sort" class="form-label">Order by</label>
            <select id="sort" name="sort" class="form-input">@foreach(['name' => 'Name', 'overdue' => 'Most overdue now', 'late' => 'Most finished late'] as $v => $l)<option value="{{ $v }}" @selected(($filters['sort'] ?? 'name') === $v)>{{ $l }}</option>@endforeach</select></div>
        <button class="btn-secondary">Show</button>
        <a href="{{ route('directives.report', array_merge(request()->query(), ['export' => 'csv'])) }}" class="btn-secondary">CSV</a>
    </form>

    <p class="mb-3 text-sm text-gray-600">Officers under you, with the directive parts and tasks given to them between {{ $from->format('j M Y') }} and {{ $to->format('j M Y') }}. Personal tasks are not counted. "Overdue now" counts everything still open past its date, whenever it was given.</p>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Officer</th><th class="text-right">Directives</th><th class="text-right">Completed</th><th class="text-right">Tasks</th><th class="text-right">Done</th><th class="text-right">Finished late</th><th class="text-right">Overdue now</th><th class="text-right">On time</th></tr></thead>
            <tbody>
                @forelse($rows as $r)
                    <tr>
                        <td><div class="font-medium">{{ $r['user']->name }}</div><div class="text-xs text-gray-500">{{ $r['user']->designation }} · {{ $r['user']->directorate?->abbreviation ?? 'Office of the EC' }}</div></td>
                        <td class="text-right">{{ $r['directives'] }}</td>
                        <td class="text-right">{{ $r['directives_done'] }}</td>
                        <td class="text-right">{{ $r['tasks'] }}</td>
                        <td class="text-right">{{ $r['tasks_done'] }}</td>
                        <td @class(['text-right', 'text-amber-700' => $r['late']])>{{ $r['late'] }}</td>
                        <td @class(['text-right', 'font-semibold text-red-700' => $r['overdue']])>{{ $r['overdue'] }}</td>
                        <td class="text-right">{{ $r['on_time'] === null ? '–' : $r['on_time'].'%' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-6 text-center text-gray-500">Nothing was given to officers under you in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-app-layout>
