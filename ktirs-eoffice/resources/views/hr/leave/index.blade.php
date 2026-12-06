<x-app-layout title="Leave register">
    <x-slot name="header">Leave register {{ $year }}</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600"><strong>{{ $onLeaveToday }}</strong> on leave today · {{ number_format($records->total()) }} {{ Str::plural('record', $records->total()) }} shown.</p>
        <div class="flex gap-2">
            <a href="{{ route('hr.leave.calendar') }}" class="btn-secondary"><x-icon name="calendar" class="h-4 w-4" /> Calendar</a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Export CSV</a>
        </div>
    </div>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Name or file number"></div>
        <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" min="2000" max="2100" value="{{ $year }}" class="form-input"></div>
        <div>
            <label for="type" class="form-label">Leave</label>
            <select id="type" name="type" class="form-input"><option value="">All</option>@foreach($types as $t)<option value="{{ $t->id }}" @selected(($filters['type'] ?? '') == $t->id)>{{ $t->name }}</option>@endforeach</select>
        </div>
        <div>
            <label for="directorate" class="form-label">Directorate</label>
            <select id="directorate" name="directorate" class="form-input"><option value="">All</option>@foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }}</option>@endforeach</select>
        </div>
        <div>
            <label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="">All</option>
                @foreach(['current' => 'On leave today', 'upcoming' => 'Starting later', 'granted' => 'Granted', 'cancelled' => 'Cancelled'] as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="col-span-2 flex items-end gap-2 lg:col-span-6"><button class="btn-primary">Filter</button><a href="{{ route('hr.leave.index') }}" class="btn-secondary">Clear</a></div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Officer</th><th>Leave</th><th>Dates</th><th class="text-right">Days</th><th class="hidden lg:table-cell">Application / relief</th></tr></thead>
            <tbody>
            @forelse($records as $r)
                <tr @class(['opacity-60' => $r->status === 'cancelled'])>
                    <td><a href="{{ route('hr.staff.show', $r->staff) }}#leave" class="font-medium text-brand-800 hover:underline">{{ $r->staff->formalName() }}</a><div class="text-xs text-gray-500">{{ $r->staff->directorate?->abbreviation ?? 'Office of the EC' }}</div></td>
                    <td>{{ $r->type->name }}@if($r->status === 'cancelled')<div class="text-xs text-red-700">Cancelled</div>@elseif($r->start_date->lte(today()) && $r->end_date->gte(today()))<div class="text-xs text-teal-700">On leave now</div>@endif</td>
                    <td class="whitespace-nowrap">{{ $r->start_date->format('j M') }} – {{ $r->end_date->format('j M Y') }}<div class="text-xs text-gray-500">Resume {{ $r->resumption_date->format('D j M') }}</div></td>
                    <td class="text-right">{{ $r->days }}</td>
                    <td class="hidden text-xs lg:table-cell">
                        @if($r->document)<a href="{{ route('documents.show', $r->document) }}" class="text-brand-700 hover:underline">{{ $r->document->reference }}</a>@else Recorded by HR @endif
                        @if($r->relief)<div class="text-gray-500">Relief: {{ $r->relief->name }}</div>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">No leave matches.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $records->links() }}</div>
</x-app-layout>
