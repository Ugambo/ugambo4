<x-app-layout title="Record attendance">
    <x-slot name="header">Record or correct a day</x-slot>
    @include('attendance.nav')

    <div class="max-w-xl">
        <form method="POST" action="{{ route('attendance.record.store') }}" class="card space-y-4 p-5">
            @csrf
            <p class="text-sm text-gray-600">For officers who could not clock in themselves (no computer, a forgotten clock-in, a fault). The record shows who entered it and why, and absence or lateness that no longer stands is closed.</p>
            <div>
                <label for="staff_record_id" class="form-label">Officer</label>
                <select id="staff_record_id" name="staff_record_id" required class="form-input">
                    <option value="">Choose…</option>
                    @foreach($people as $p)<option value="{{ $p->id }}" @selected(old('staff_record_id', $chosen?->id) == $p->id)>{{ $p->formalName() }} ({{ $p->file_number }})</option>@endforeach
                </select>
                @error('staff_record_id')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div><label for="work_date" class="form-label">Day</label><input id="work_date" type="date" name="work_date" value="{{ old('work_date', $date->toDateString()) }}" max="{{ today()->toDateString() }}" required class="form-input">@error('work_date')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="clock_in" class="form-label">Time in</label><input id="clock_in" type="time" name="clock_in" value="{{ old('clock_in', $existing?->clock_in_at?->format('H:i')) }}" required class="form-input">@error('clock_in')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="clock_out" class="form-label">Time out</label><input id="clock_out" type="time" name="clock_out" value="{{ old('clock_out', $existing?->clock_out_at?->format('H:i')) }}" class="form-input">@error('clock_out')<p class="form-error">{{ $message }}</p>@enderror</div>
            </div>
            @if($existing)<p class="text-xs text-gray-500">Now recorded: {{ $existing->status->label() }}@if($existing->clock_in_at), in {{ $existing->clock_in_at->format('H:i') }}@endif @if($existing->clock_out_at), out {{ $existing->clock_out_at->format('H:i') }}@endif.</p>@endif
            <div><label for="note" class="form-label">Reason</label><input id="note" name="note" value="{{ old('note') }}" maxlength="300" required class="form-input" placeholder="e.g. Signed the paper register at the gate">@error('note')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="flex gap-2"><button class="btn-primary">Save</button><a href="{{ route('attendance.register', ['date' => $date->toDateString()]) }}" class="btn-secondary">Back</a></div>
        </form>
    </div>
</x-app-layout>
