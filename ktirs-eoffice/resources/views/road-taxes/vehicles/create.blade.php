@php
    $existing = $mode === 'existing';
    $plateList = $plates->map(fn ($p) => ['id' => $p->id, 'number' => $p->number, 'category' => $p->category->value, 'office' => $p->revenue_centre_id])->values();
@endphp
<x-app-layout :title="$existing ? 'Add a vehicle registered before' : 'Register a vehicle'">
    <x-slot name="header">{{ $existing ? 'Add a vehicle registered before' : 'Register a vehicle' }}</x-slot>
    @include('road-taxes.partials.nav')

    <form method="POST" action="{{ route('road-taxes.vehicles.store') }}" class="mx-auto max-w-4xl space-y-6"
          x-data="{
              type: @js(old('vehicle_type', 'private_car')), office: @js((string) old('revenue_centre_id', $offices->count() === 1 ? $offices->first()->id : '')),
              plateId: @js((string) old('plate_id', '')), withLicence: @js((bool) old('with_licence', ! $existing)),
              plates: @js($plateList), categories: @js($plateCategories), fees: @js($fees),
              get choices() { return this.plates.filter(p => p.category === this.categories[this.type] && (String(p.office) === this.office || p.office === null)); },
              fee(kind) { const f = (this.fees[this.type] || {})[kind]; return f && f.amount !== null ? '₦' + Number(f.amount).toLocaleString('en-NG', {minimumFractionDigits: 2}) : 'not in the fee schedule: enter it'; },
          }">
        @csrf
        <input type="hidden" name="mode" value="{{ $mode }}">

        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Vehicle</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div><label for="vehicle_type" class="form-label">Type</label>
                    <select id="vehicle_type" name="vehicle_type" x-model="type" required class="form-input">@foreach($types as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                <div><label for="make" class="form-label">Make</label><input id="make" name="make" value="{{ old('make') }}" maxlength="60" class="form-input" placeholder="e.g. Toyota"></div>
                <div><label for="model" class="form-label">Model</label><input id="model" name="model" value="{{ old('model') }}" maxlength="60" class="form-input" placeholder="e.g. Corolla"></div>
                <div><label for="colour" class="form-label">Colour</label><input id="colour" name="colour" value="{{ old('colour') }}" maxlength="30" class="form-input"></div>
                <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" min="1950" max="{{ now()->year + 1 }}" value="{{ old('year') }}" class="form-input"></div>
                <div class="hidden sm:block"></div>
                <div><label for="chassis_number" class="form-label">Chassis number</label><input id="chassis_number" name="chassis_number" value="{{ old('chassis_number') }}" maxlength="40" class="form-input font-mono"></div>
                <div><label for="engine_number" class="form-label">Engine number</label><input id="engine_number" name="engine_number" value="{{ old('engine_number') }}" maxlength="40" class="form-input font-mono"></div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Owner</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div><label for="owner_name" class="form-label">Name</label><input id="owner_name" name="owner_name" required value="{{ old('owner_name') }}" maxlength="200" class="form-input"></div>
                <div><label for="owner_phone" class="form-label">Phone</label><input id="owner_phone" name="owner_phone" value="{{ old('owner_phone') }}" maxlength="30" class="form-input"></div>
                <div><label for="owner_address" class="form-label">Address</label><input id="owner_address" name="owner_address" value="{{ old('owner_address') }}" maxlength="255" class="form-input"></div>
                <div><label for="owner_tin" class="form-label">TIN (if any)</label><input id="owner_tin" name="owner_tin" value="{{ old('owner_tin') }}" maxlength="30" class="form-input"></div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h2 class="font-semibold">{{ $existing ? 'Registration' : 'Registration and fee' }}</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div><label for="revenue_centre_id" class="form-label">Office</label>
                    <select id="revenue_centre_id" name="revenue_centre_id" x-model="office" required class="form-input"><option value="">Choose…</option>@foreach($offices as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select></div>
                <div><label for="registered_on" class="form-label">{{ $existing ? 'Registered on (if known)' : 'Date' }}</label>
                    <input id="registered_on" name="registered_on" type="date" @required(! $existing) value="{{ old('registered_on', $existing ? '' : today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input"></div>
                @if($existing)
                    <div><label for="plate_number" class="form-label">Plate number</label><input id="plate_number" name="plate_number" required value="{{ old('plate_number') }}" maxlength="20" class="form-input font-mono uppercase" placeholder="e.g. KTN 123 AA"></div>
                @else
                    <div><label for="plate_id" class="form-label">Plate from stock</label>
                        <select id="plate_id" name="plate_id" x-model="plateId" class="form-input">
                            <option value="">— None: enter the number —</option>
                            <template x-for="p in choices" :key="p.id"><option :value="String(p.id)" x-text="p.number + (p.office === null ? ' (headquarters)' : '')"></option></template>
                        </select>
                        <p class="mt-1 text-xs text-gray-500" x-show="office && choices.length === 0">No plates of this category in stock at this office.</p></div>
                    <div x-show="plateId === ''"><label for="plate_number" class="form-label">Or plate number (issued elsewhere)</label><input id="plate_number" name="plate_number" value="{{ old('plate_number') }}" maxlength="20" class="form-input font-mono uppercase"></div>
                    <div><label for="amount" class="form-label">Registration fee (₦)</label><input id="amount" name="amount" type="number" step="0.01" min="0" value="{{ old('amount') }}" class="form-input">
                        <p class="mt-1 text-xs text-gray-500">Blank = the fee schedule: <span x-text="fee('registration')"></span></p></div>
                    <div><label for="receipt_reference" class="form-label">Receipt or payment reference</label><input id="receipt_reference" name="receipt_reference" required value="{{ old('receipt_reference') }}" maxlength="100" class="form-input"></div>
                    <div><label for="road_agent_id" class="form-label">Agent (if any)</label>
                        <select id="road_agent_id" name="road_agent_id" class="form-input"><option value="">None</option>@foreach($agents as $a)<option value="{{ $a->id }}" @selected((int) old('road_agent_id') === $a->id)>{{ $a->label() }}</option>@endforeach</select></div>
                    <div><label for="number" class="form-label">Certificate number (blank = next number)</label><input id="number" name="number" value="{{ old('number') }}" maxlength="60" class="form-input"></div>
                    <div class="sm:col-span-2 rounded-md border border-gray-200 p-3">
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="with_licence" value="0"><input type="checkbox" name="with_licence" value="1" x-model="withLicence" class="rounded border-gray-300"> Also record the first vehicle licence (same receipt)</label>
                        <div x-show="withLicence" class="mt-3 max-w-xs"><label for="licence_amount" class="form-label">Vehicle licence fee (₦)</label><input id="licence_amount" name="licence_amount" type="number" step="0.01" min="0" value="{{ old('licence_amount') }}" class="form-input">
                            <p class="mt-1 text-xs text-gray-500">Blank = <span x-text="fee('vehicle_licence')"></span></p></div>
                    </div>
                @endif
            </div>
        </section>

        <div class="flex flex-wrap gap-2"><button class="btn-primary">{{ $existing ? 'Add to the register' : 'Register' }}</button><a href="{{ route('road-taxes.vehicles.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
