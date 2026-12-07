@php $new = ! $vehicle->exists; @endphp
<x-app-layout :title="$new ? 'Add a vehicle' : 'Edit '.$vehicle->plate_number">
    <x-slot name="header">{{ $new ? 'Add a vehicle to the fleet' : 'Edit '.$vehicle->plate_number }}</x-slot>
    @include('transport.partials.nav')

    <form method="POST" action="{{ $new ? route('transport.fleet.store') : route('transport.fleet.update', $vehicle) }}" class="card mx-auto max-w-4xl">@csrf
        @unless($new) @method('PUT') @endunless
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-3 [&>*]:min-w-0">
            <div><label for="plate_number" class="form-label">Plate number</label><input id="plate_number" name="plate_number" required maxlength="20" value="{{ old('plate_number', $vehicle->plate_number) }}" class="form-input uppercase">@error('plate_number')<p class="form-error">{{ $message }}</p>@enderror</div>
            @if($new)
                <div><label for="fleet_no" class="form-label">Fleet number</label><input id="fleet_no" name="fleet_no" maxlength="60" value="{{ old('fleet_no') }}" placeholder="Leave blank to number it" class="form-input">@error('fleet_no')<p class="form-error">{{ $message }}</p>@enderror</div>
            @endif
            <div><label for="kind" class="form-label">Kind</label>
                <select id="kind" name="kind" class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind', $vehicle->kind?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="make" class="form-label">Make</label><input id="make" name="make" required maxlength="100" value="{{ old('make', $vehicle->make) }}" placeholder="e.g. Toyota" class="form-input">@error('make')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="model" class="form-label">Model</label><input id="model" name="model" maxlength="100" value="{{ old('model', $vehicle->model) }}" placeholder="e.g. Hilux" class="form-input"></div>
            <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" min="1970" max="{{ today()->year + 1 }}" value="{{ old('year', $vehicle->year) }}" class="form-input">@error('year')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="colour" class="form-label">Colour</label><input id="colour" name="colour" maxlength="40" value="{{ old('colour', $vehicle->colour) }}" class="form-input"></div>
            <div><label for="fuel_type" class="form-label">Fuel</label>
                <select id="fuel_type" name="fuel_type" class="form-input">@foreach($fuels as $v => $l)<option value="{{ $v }}" @selected(old('fuel_type', $vehicle->fuel_type?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="seats" class="form-label">Seats (with the driver)</label><input id="seats" name="seats" type="number" min="1" max="80" value="{{ old('seats', $vehicle->seats) }}" class="form-input"></div>
            <div><label for="chassis_number" class="form-label">Chassis number</label><input id="chassis_number" name="chassis_number" maxlength="60" value="{{ old('chassis_number', $vehicle->chassis_number) }}" class="form-input"></div>
            <div><label for="engine_number" class="form-label">Engine number</label><input id="engine_number" name="engine_number" maxlength="60" value="{{ old('engine_number', $vehicle->engine_number) }}" class="form-input"></div>
            <div><label for="acquired_on" class="form-label">Acquired on</label><input id="acquired_on" name="acquired_on" type="date" max="{{ today()->toDateString() }}" value="{{ old('acquired_on', $vehicle->acquired_on?->toDateString()) }}" class="form-input">@error('acquired_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="cost" class="form-label">Cost (₦)</label><input id="cost" name="cost" type="number" step="0.01" min="0" value="{{ old('cost', $vehicle->cost) }}" class="form-input"></div>
            @if($new)
                <div><label for="odometer" class="form-label">Odometer now (km)</label><input id="odometer" name="odometer" type="number" min="0" required value="{{ old('odometer', 0) }}" class="form-input">@error('odometer')<p class="form-error">{{ $message }}</p>@enderror</div>
                <p class="text-sm font-semibold text-gray-700 sm:col-span-3">Papers and service</p>
                <div><label for="insurance_expires_on" class="form-label">Insurance expires</label><input id="insurance_expires_on" name="insurance_expires_on" type="date" value="{{ old('insurance_expires_on') }}" class="form-input"></div>
                <div><label for="licence_expires_on" class="form-label">Vehicle licence expires</label><input id="licence_expires_on" name="licence_expires_on" type="date" value="{{ old('licence_expires_on') }}" class="form-input"></div>
                <div><label for="roadworthiness_expires_on" class="form-label">Roadworthiness expires</label><input id="roadworthiness_expires_on" name="roadworthiness_expires_on" type="date" value="{{ old('roadworthiness_expires_on') }}" class="form-input"></div>
                <div><label for="next_service_km" class="form-label">Next service at (km)</label><input id="next_service_km" name="next_service_km" type="number" min="0" value="{{ old('next_service_km') }}" class="form-input"></div>
                <div><label for="next_service_on" class="form-label">or by (date)</label><input id="next_service_on" name="next_service_on" type="date" value="{{ old('next_service_on') }}" class="form-input"></div>
                <p class="text-sm font-semibold text-gray-700 sm:col-span-3">Attached to (optional; you can do this later)</p>
                <div><label for="department_id" class="form-label">Unit</label>
                    <select id="department_id" name="department_id" class="form-input"><option value="">—</option>
                        @foreach($units as $u)<option value="{{ $u->id }}" @selected((int) old('department_id') === $u->id)>{{ $u->name }} ({{ $u->directorate?->abbreviation }})</option>@endforeach</select></div>
                <div><label for="directorate_id" class="form-label">or department</label>
                    <select id="directorate_id" name="directorate_id" class="form-input"><option value="">Transport pool</option>
                        @foreach($directorates as $d)<option value="{{ $d->id }}" @selected((int) old('directorate_id') === $d->id)>{{ $d->name }}</option>@endforeach</select></div>
                <div><label for="assigned_user_id" class="form-label">Official vehicle of</label>
                    <select id="assigned_user_id" name="assigned_user_id" class="form-input"><option value="">Nobody</option>
                        @foreach($people as $p)<option value="{{ $p->id }}" @selected((int) old('assigned_user_id') === $p->id)>{{ $p->name }} ({{ $p->staff_id }})</option>@endforeach</select></div>
                <div><label for="driver_id" class="form-label">Regular driver</label>
                    <select id="driver_id" name="driver_id" class="form-input"><option value="">None</option>
                        @foreach($driverChoices as $d)<option value="{{ $d['id'] }}" @selected((int) old('driver_id') === $d['id'])>{{ $d['name'] }}</option>@endforeach</select>
                    @error('driver_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            @endif
            <div class="sm:col-span-3"><label for="notes" class="form-label">Notes</label><textarea id="notes" name="notes" rows="2" maxlength="2000" class="form-input">{{ old('notes', $vehicle->notes) }}</textarea></div>
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">{{ $new ? 'Add to the fleet' : 'Save' }}</button>
            <a href="{{ $new ? route('transport.fleet.index') : route('transport.fleet.show', $vehicle) }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
