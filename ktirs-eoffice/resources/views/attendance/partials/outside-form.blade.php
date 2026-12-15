<form method="POST" action="{{ route('attendance.outside.store') }}" class="mt-3 space-y-3">
    @csrf
    @if($people->isNotEmpty())
        <div>
            <label for="od_staff" class="form-label">Officer</label>
            <select id="od_staff" name="staff_record_id" class="form-input">
                <option value="">Myself</option>
                @foreach($people as $p)<option value="{{ $p->id }}" @selected(old('staff_record_id') == $p->id)>{{ $p->formalName() }} ({{ $p->file_number }})</option>@endforeach
            </select>
            <p class="form-help">Recorded for someone under you, it is confirmed at once.</p>
        </div>
    @endif
    <div class="grid grid-cols-2 gap-2">
        <div><label for="od_from" class="form-label">First day</label><input id="od_from" type="date" name="starts_on" value="{{ old('starts_on', today()->toDateString()) }}" required class="form-input"></div>
        <div><label for="od_to" class="form-label">Last day</label><input id="od_to" type="date" name="ends_on" value="{{ old('ends_on', today()->toDateString()) }}" required class="form-input"></div>
    </div>
    <div><label for="od_place" class="form-label">Where</label><input id="od_place" name="place" value="{{ old('place') }}" maxlength="150" required class="form-input" placeholder="e.g. Funtua area office"></div>
    <div><label for="od_reason" class="form-label">Official work</label><textarea id="od_reason" name="reason" rows="2" maxlength="500" required class="form-input" placeholder="e.g. Tax audit field visit">{{ old('reason') }}</textarea></div>
    <button class="btn-secondary btn-sm">Send</button>
</form>
