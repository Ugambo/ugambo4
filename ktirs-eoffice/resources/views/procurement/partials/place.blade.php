{{-- Department, unit, place and custodian for an asset. Needs $directorates, $units, $staff and $asset (or null). --}}
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2" x-data="{ dir: @jsv((string) old('directorate_id', $asset?->directorate_id)) }">
    <div><label for="directorate_id" class="form-label">Department</label>
        <select id="directorate_id" name="directorate_id" x-model="dir" class="form-input"><option value="">None (for example a building)</option>
            @foreach($directorates as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
        @error('directorate_id')<p class="form-error">{{ $message }}</p>@enderror</div>
    <div><label for="department_id" class="form-label">Unit or office (optional)</label>
        <select id="department_id" name="department_id" class="form-input"><option value="">—</option>
            @foreach($units as $u)<option value="{{ $u->id }}" x-bind:hidden="dir != '{{ $u->directorate_id }}'" @selected(old('department_id', $asset?->department_id) == $u->id)>{{ $u->name }}</option>@endforeach</select>
        @error('department_id')<p class="form-error">{{ $message }}</p>@enderror</div>
    <div><label for="location" class="form-label">Place</label><input id="location" name="location" maxlength="255" value="{{ old('location', $asset?->location) }}" placeholder="Building, floor, room" class="form-input">
        @error('location')<p class="form-error">{{ $message }}</p>@enderror</div>
    <div><label for="custodian_id" class="form-label">Custodian (optional)</label>
        <select id="custodian_id" name="custodian_id" class="form-input"><option value="">—</option>
            @foreach($staff as $s)<option value="{{ $s->id }}" @selected(old('custodian_id', $asset?->custodian_id) == $s->id)>{{ $s->name }}</option>@endforeach</select>
        @error('custodian_id')<p class="form-error">{{ $message }}</p>@enderror</div>
</div>
