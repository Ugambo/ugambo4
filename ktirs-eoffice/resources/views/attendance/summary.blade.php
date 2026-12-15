<x-app-layout title="Attendance summary">
    <x-slot name="header">Attendance summary</x-slot>
    @include('attendance.nav')

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 p-4">
        <div><label for="from" class="form-label">From</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}" class="form-input"></div>
        <div><label for="to" class="form-label">To</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input"></div>
        <div><label for="directorate" class="form-label">Department</label><select id="directorate" name="directorate" class="form-input"><option value="">All</option>@foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }}</option>@endforeach</select></div>
        <div><label for="sort" class="form-label">Order</label><select id="sort" name="sort" class="form-input">@foreach(['name' => 'By department and name', 'late' => 'Most minutes late', 'absent' => 'Most absences', 'punctuality' => 'Least on time'] as $v => $l)<option value="{{ $v }}" @selected(($filters['sort'] ?? 'name') === $v)>{{ $l }}</option>@endforeach</select></div>
        <button class="btn-secondary">Show</button>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Export CSV</a>
    </form>

    <p class="mb-3 text-sm text-gray-600">{{ $from->format('j M Y') }} – {{ $to->format('j M Y') }}: {{ $rows->first()['working'] ?? 0 }} working days. {{ $totals['present'] + $totals['late'] }} days at work, {{ $totals['late'] }} of them late; {{ $totals['absent'] }} absences.</p>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Officer</th><th class="text-right">Present</th><th class="text-right">Late</th><th class="text-right">Absent</th><th class="text-right">Excused</th><th class="text-right">Leave</th><th class="text-right">Outside</th><th class="text-right">Min. late</th><th class="text-right">Avg. in</th><th class="text-right">On time</th></tr></thead>
            <tbody>
            @forelse($rows as $r)
                <tr>
                    <td><span class="font-medium">{{ $r['staff']->formalName() }}</span><div class="text-xs text-gray-500">{{ $r['staff']->file_number }} · {{ $r['staff']->directorate?->abbreviation ?? 'Office of the EC' }}</div></td>
                    <td class="text-right">{{ $r['present'] }}</td>
                    <td class="text-right">{{ $r['late'] }}</td>
                    <td @class(['text-right', 'font-semibold text-red-700' => $r['absent'] > 0])>{{ $r['absent'] }}</td>
                    <td class="text-right">{{ $r['excused'] }}</td>
                    <td class="text-right">{{ $r['on_leave'] }}</td>
                    <td class="text-right">{{ $r['outside'] }}</td>
                    <td class="text-right">{{ $r['late_minutes'] }}</td>
                    <td class="text-right">{{ $r['average_in'] ?? '—' }}</td>
                    <td class="text-right">{{ $r['punctuality'] !== null ? $r['punctuality'].'%' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="py-6 text-center text-gray-500">No officers.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="mt-2 text-xs text-gray-500">"On time" is the share of days at work that were not late.</p>
</x-app-layout>
