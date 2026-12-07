<x-app-layout title="Book an offence">
    <x-slot name="header">Book an offence</x-slot>
    @include('road-taxes.partials.nav')

    <form method="POST" action="{{ route('road-taxes.offences.store') }}" class="card mx-auto max-w-3xl"
          x-data="{ offence: @js(old('offence', 'no_licence')), fines: @js($fines),
                    hint() { const f = this.fines[this.offence]; return f !== null && f !== undefined ? 'Blank = ₦' + Number(f).toLocaleString('en-NG', {minimumFractionDigits: 2}) + ' (fee schedule)' : 'Not in the fee schedule: enter it'; } }">@csrf
        @if($vehicle)
            <div class="border-b border-gray-100 px-4 py-3 text-sm">On the register: <a href="{{ route('road-taxes.vehicles.show', $vehicle) }}" class="font-mono text-brand-700 hover:underline">{{ $vehicle->plate_number }}</a> · {{ $vehicle->description() }} · {{ $vehicle->owner_name }}</div>
        @endif
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="offence" class="form-label">Offence</label><select id="offence" name="offence" x-model="offence" class="form-input">@foreach($offences as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
            <div><label for="revenue_centre_id" class="form-label">Office</label><select id="revenue_centre_id" name="revenue_centre_id" required class="form-input">@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) old('revenue_centre_id', $vehicle?->revenue_centre_id) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
            <div><label for="offence_on" class="form-label">Date</label><input id="offence_on" name="offence_on" type="date" required value="{{ old('offence_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input"></div>
            <div><label for="location" class="form-label">Where</label><input id="location" name="location" required value="{{ old('location') }}" maxlength="200" placeholder="e.g. Funtua motor park" class="form-input"></div>
            <div><label for="plate_number" class="form-label">Plate number (if any)</label><input id="plate_number" name="plate_number" value="{{ old('plate_number', $plate) }}" maxlength="20" class="form-input font-mono uppercase"></div>
            <div><label for="offender_name" class="form-label">Driver or owner</label><input id="offender_name" name="offender_name" required value="{{ old('offender_name', $vehicle?->owner_name) }}" maxlength="200" class="form-input"></div>
            <div><label for="offender_phone" class="form-label">Phone</label><input id="offender_phone" name="offender_phone" value="{{ old('offender_phone', $vehicle?->owner_phone) }}" maxlength="30" class="form-input"></div>
            <div><label for="fine" class="form-label">Fine (₦)</label><input id="fine" name="fine" type="number" step="0.01" min="0.01" value="{{ old('fine') }}" class="form-input"><p class="mt-1 text-xs text-gray-500" x-text="hint()"></p></div>
            <div><label for="number" class="form-label">Ticket number (blank = next)</label><input id="number" name="number" value="{{ old('number') }}" maxlength="60" class="form-input"></div>
            <div class="flex items-end"><label class="flex items-center gap-2 pb-2 text-sm"><input type="hidden" name="impounded" value="0"><input type="checkbox" name="impounded" value="1" @checked(old('impounded')) class="rounded border-gray-300"> The vehicle is held</label></div>
            <div class="sm:col-span-2"><label for="note" class="form-label">Note</label><textarea id="note" name="note" rows="2" maxlength="500" class="form-input">{{ old('note') }}</textarea></div>
        </div>
        <div class="flex flex-wrap gap-2 border-t border-gray-100 px-4 py-3"><button class="btn-primary">Book</button><a href="{{ route('road-taxes.offences.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
