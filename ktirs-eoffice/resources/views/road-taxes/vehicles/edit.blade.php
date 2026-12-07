<x-app-layout :title="'Edit '.$vehicle->plate_number">
    <x-slot name="header">Edit {{ $vehicle->plate_number }}</x-slot>
    @include('road-taxes.partials.nav')

    <form method="POST" action="{{ route('road-taxes.vehicles.update', $vehicle) }}" class="card mx-auto max-w-3xl">@csrf @method('PUT')
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div><label for="vehicle_type" class="form-label">Type</label>
                <select id="vehicle_type" name="vehicle_type" required class="form-input">@foreach($types as $v => $l)<option value="{{ $v }}" @selected(old('vehicle_type', $vehicle->vehicle_type->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            @foreach(['make' => 'Make', 'model' => 'Model', 'colour' => 'Colour', 'year' => 'Year', 'chassis_number' => 'Chassis number', 'engine_number' => 'Engine number'] as $f => $l)
                <div><label for="{{ $f }}" class="form-label">{{ $l }}</label><input id="{{ $f }}" name="{{ $f }}" value="{{ old($f, $vehicle->$f) }}" @if($f === 'year') type="number" min="1950" max="{{ now()->year + 1 }}" @endif class="form-input"></div>
            @endforeach
            <div><label for="owner_phone" class="form-label">Owner's phone</label><input id="owner_phone" name="owner_phone" value="{{ old('owner_phone', $vehicle->owner_phone) }}" maxlength="30" class="form-input"></div>
            <div><label for="owner_tin" class="form-label">Owner's TIN</label><input id="owner_tin" name="owner_tin" value="{{ old('owner_tin', $vehicle->owner_tin) }}" maxlength="30" class="form-input"></div>
            <div class="sm:col-span-3"><label for="owner_address" class="form-label">Owner's address</label><input id="owner_address" name="owner_address" value="{{ old('owner_address', $vehicle->owner_address) }}" maxlength="255" class="form-input"></div>
            <div class="sm:col-span-3"><label for="note" class="form-label">Note</label><textarea id="note" name="note" rows="3" maxlength="2000" class="form-input">{{ old('note', $vehicle->note) }}</textarea></div>
            <p class="text-sm text-gray-600 sm:col-span-3">The owner's name changes only with a change of ownership, recorded on the vehicle's page with its fee.</p>
        </div>
        <div class="flex flex-wrap gap-2 border-t border-gray-100 px-4 py-3"><button class="btn-primary">Save</button><a href="{{ route('road-taxes.vehicles.show', $vehicle) }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
