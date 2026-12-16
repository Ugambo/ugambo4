<x-app-layout title="Daily attendance register">
    <x-slot name="header">Daily register</x-slot>
    @include('attendance.nav')

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <div><label for="date" class="form-label">Day</label><input id="date" type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input"></div>
            <div><label for="directorate" class="form-label">Department</label><select id="directorate" name="directorate" class="form-input"><option value="">All</option>@foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }}</option>@endforeach</select></div>
            <div><label for="status" class="form-label">Show</label><select id="status" name="status" class="form-input"><option value="">Everyone</option>@foreach(\App\Enums\AttendanceStatus::options() + ['none' => 'Not recorded'] as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
            <button class="btn-secondary">Show</button>
        </form>
        <div class="flex gap-2">
            @if($canRecord)<a href="{{ route('attendance.record', ['date' => $date->toDateString()]) }}" class="btn-secondary"><x-icon name="pencil" class="h-4 w-4" /> Record a day</a>@endif
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Export CSV</a>
        </div>
    </div>

    <div class="mb-4 grid grid-cols-3 gap-3 text-center sm:grid-cols-7">
        @foreach(\App\Enums\AttendanceStatus::cases() as $s)
            <div class="card px-2 py-3"><div class="text-2xl font-bold">{{ $tally[$s->value] }}</div><div class="text-xs text-gray-500">{{ $s->label() }}</div></div>
        @endforeach
        <div class="card px-2 py-3"><div class="text-2xl font-bold text-gray-500">{{ $notRecorded }}</div><div class="text-xs text-gray-500">Not recorded</div></div>
    </div>
    @unless($working)<p class="mb-3 text-sm text-gray-600">{{ $date->format('l j F') }} is not a working day.</p>@endunless

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Officer</th><th>Status</th><th>In</th><th>Out</th><th>Worked</th><th class="hidden lg:table-cell">Remarks</th>@if($canRecord)<th></th>@endif</tr></thead>
            <tbody>
            @forelse($rows as ['staff' => $s, 'day' => $d])
                <tr>
                    <td><span class="font-medium">{{ $s->formalName() }}</span><div class="text-xs text-gray-500">{{ $s->file_number }} · {{ $s->directorate?->abbreviation ?? 'Office of the EC' }}</div></td>
                    <td>@if($d)<span class="badge {{ $d->status->badgeClasses() }}">{{ $d->status->label() }}</span>@if($d->late_minutes)<div class="text-xs text-gray-500">{{ $d->late_minutes }} min late</div>@endif @else<span class="text-xs text-gray-400">Not recorded</span>@endif</td>
                    <td>{{ $d?->clock_in_at?->format('H:i') ?? '—' }}</td>
                    <td>{{ $d?->clock_out_at?->format('H:i') ?? '—' }}</td>
                    <td>{{ $d?->workedLabel() ?? '—' }}</td>
                    <td class="hidden text-xs text-gray-500 lg:table-cell">{{ $d?->device ? 'Fingerprint: '.$d->device->name.($d->remarks ? '. ' : '') : '' }}{{ $d?->remarks }}</td>
                    @if($canRecord)<td class="text-right">@if($s->user_id !== auth()->id())<a href="{{ route('attendance.record', ['staff' => $s->id, 'date' => $date->toDateString()]) }}" class="text-xs text-brand-700 hover:underline">{{ $d?->clock_in_at ? 'Correct' : 'Record' }}</a>@endif</td>@endif
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No officers.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="mt-2 text-xs text-gray-500">Officers who must clock in ({{ $total }}). Absences are marked after the close of each working day; those on leave, on confirmed outside duty or on approved travel are marked so instead.</p>
</x-app-layout>
