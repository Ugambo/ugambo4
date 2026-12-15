<x-app-layout title="Attendance exceptions">
    <x-slot name="header">Attendance exceptions</x-slot>
    @include('attendance.nav')

    <div class="mb-4 flex flex-wrap gap-1 text-xs">
        @foreach(['explained' => ['Explained: to decide', $counts['explained'] ?? 0], 'open' => ['Waiting for the officer', $counts['open'] ?? 0], 'resolved' => ['Decided', null], 'all' => ['All', null]] as $v => [$label, $n])
            <a href="{{ route('attendance.exceptions', array_filter(['status' => $v] + \Illuminate\Support\Arr::except($filters, 'status'))) }}" @class(['rounded-full border px-2 py-0.5', 'border-brand-700 bg-brand-700 text-white' => $filters['status'] === $v, 'border-gray-300' => $filters['status'] !== $v])>{{ $label }}@if($n !== null) {{ $n }}@endif</a>
        @endforeach
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 p-4">
        <input type="hidden" name="status" value="{{ $filters['status'] }}">
        <div><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input w-56" placeholder="Name or file number"></div>
        <div><label for="kind" class="form-label">Kind</label><select id="kind" name="kind" class="form-input"><option value="">All</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="directorate" class="form-label">Department</label><select id="directorate" name="directorate" class="form-input"><option value="">All</option>@foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }}</option>@endforeach</select></div>
        <button class="btn-secondary">Filter</button>
    </form>

    <div class="card divide-y divide-gray-100">
        @forelse($exceptions as $ex)
            <div class="px-5 py-3 text-sm">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <a href="{{ route('hr.staff.show', $ex->staff) }}" class="font-medium text-brand-800 hover:underline">{{ $ex->staff->formalName() }}</a>
                        <span class="text-xs text-gray-500">{{ $ex->staff->file_number }} · {{ $ex->staff->directorate?->abbreviation ?? 'Office of the EC' }}</span>
                        <div>{{ $ex->work_date->format('D j M Y') }}: <strong>{{ $ex->detail() }}</strong></div>
                    </div>
                    <span class="badge {{ $ex->badgeClasses() }}">{{ $ex->statusLabel() }}</span>
                </div>
                @if($ex->explanation)<p class="mt-1 rounded bg-gray-50 px-3 py-2 text-gray-700">“{{ $ex->explanation }}”</p>@endif
                @if($ex->isResolved())
                    <p class="mt-1 text-xs text-gray-500">{{ $ex->resolver?->name }}, {{ $ex->resolved_at?->format('j M Y') }}@if($ex->resolution_note): {{ $ex->resolution_note }}@endif</p>
                @elseif($manager && $ex->staff->user_id !== auth()->id())
                    <form method="POST" action="{{ route('attendance.resolve', $ex) }}" class="mt-2 flex flex-wrap items-center gap-2">
                        @csrf
                        <label for="r{{ $ex->id }}" class="sr-only">Decision</label>
                        <select id="r{{ $ex->id }}" name="resolution" class="form-input w-auto" required>
                            @foreach($resolutions as $v => $l)@if($v !== 'leave' || $ex->kind->value === 'absent')<option value="{{ $v }}">{{ $l }}</option>@endif @endforeach
                        </select>
                        <label for="rn{{ $ex->id }}" class="sr-only">Note</label>
                        <input id="rn{{ $ex->id }}" name="note" maxlength="500" class="form-input min-w-0 flex-1" placeholder="Note to the officer (optional)">
                        <button class="btn-primary btn-sm">Decide</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="px-5 py-6 text-center text-sm text-gray-500">None.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $exceptions->links() }}</div>
    <p class="mt-2 text-xs text-gray-500">Excused, outside duty and leave clear the day. A day counted as leave takes one day of annual leave. A query is issued from Discipline.</p>
</x-app-layout>
