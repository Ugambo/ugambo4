<x-app-layout :title="$asset->exists ? 'Edit '.$asset->tag : 'Add equipment'">
    <x-slot name="header">{{ $asset->exists ? 'Edit '.$asset->tag : 'Add equipment to the register' }}</x-slot>
    @include('ict.partials.nav')

    <form method="POST" action="{{ $asset->exists ? route('ict.assets.update', $asset) : route('ict.assets.store') }}" class="card mx-auto max-w-3xl">@csrf
        @if($asset->exists)@method('PUT')@endif
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            @unless($asset->exists)
                <div class="sm:col-span-2"><label for="tag" class="form-label">Tag (leave empty for the next KTIRS number)</label><input id="tag" name="tag" maxlength="60" value="{{ old('tag') }}" placeholder="Only if it already carries a tag" class="form-input">@error('tag')<p class="form-error">{{ $message }}</p>@enderror</div>
            @endunless
            <div><label for="category" class="form-label">Kind</label>
                <select id="category" name="category" class="form-input">@foreach($categories as $v => $l)<option value="{{ $v }}" @selected(old('category', $asset->category?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="make" class="form-label">Make</label><input id="make" name="make" required maxlength="100" value="{{ old('make', $asset->make) }}" class="form-input">@error('make')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="model" class="form-label">Model</label><input id="model" name="model" maxlength="100" value="{{ old('model', $asset->model) }}" class="form-input"></div>
            <div><label for="serial_number" class="form-label">Serial number</label><input id="serial_number" name="serial_number" maxlength="100" value="{{ old('serial_number', $asset->serial_number) }}" class="form-input">@error('serial_number')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="description" class="form-label">Description (specification)</label><input id="description" name="description" maxlength="255" value="{{ old('description', $asset->description) }}" placeholder="e.g. Core i5, 8 GB, 256 GB SSD" class="form-input"></div>
            <div><label for="acquired_on" class="form-label">Acquired on</label><input id="acquired_on" name="acquired_on" type="date" max="{{ today()->toDateString() }}" value="{{ old('acquired_on', $asset->acquired_on?->toDateString()) }}" class="form-input">@error('acquired_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="cost" class="form-label">Cost (₦)</label><input id="cost" name="cost" type="number" step="0.01" min="0" value="{{ old('cost', $asset->cost) }}" class="form-input">@error('cost')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="supplier" class="form-label">Supplier</label><input id="supplier" name="supplier" maxlength="255" value="{{ old('supplier', $asset->supplier) }}" class="form-input"></div>
            <div><label for="purchase_ref" class="form-label">LPO, voucher or stores receipt</label><input id="purchase_ref" name="purchase_ref" maxlength="100" value="{{ old('purchase_ref', $asset->purchase_ref) }}" class="form-input"></div>
            <div><label for="warranty_until" class="form-label">Warranty until</label><input id="warranty_until" name="warranty_until" type="date" value="{{ old('warranty_until', $asset->warranty_until?->toDateString()) }}" class="form-input"></div>
            <div class="sm:col-span-2"><label for="notes" class="form-label">Notes</label><textarea id="notes" name="notes" rows="2" maxlength="2000" class="form-input">{{ old('notes', $asset->notes) }}</textarea></div>

            @unless($asset->exists)
                <div class="rounded-md border border-gray-200 p-3 sm:col-span-2">
                    <p class="mb-2 text-sm font-medium">Where it goes now (leave empty to keep it in the ICT store)</p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 [&>*]:min-w-0">
                        <div><label for="assigned_to" class="form-label">Issue to</label>
                            <select id="assigned_to" name="assigned_to" class="form-input"><option value="">Nobody</option>
                                @foreach($people as $p)<option value="{{ $p->id }}" @selected((int) old('assigned_to') === $p->id)>{{ $p->name }} ({{ $p->staff_id }})</option>@endforeach</select>
                            @error('assigned_to')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><label for="department_id" class="form-label">Unit (default: theirs)</label>
                            <select id="department_id" name="department_id" class="form-input"><option value="">—</option>
                                @foreach($units as $u)<option value="{{ $u->id }}" @selected((int) old('department_id') === $u->id)>{{ $u->name }} ({{ $u->directorate?->abbreviation }})</option>@endforeach</select></div>
                        <div><label for="directorate_id" class="form-label">Or a department</label>
                            <select id="directorate_id" name="directorate_id" class="form-input"><option value="">—</option>
                                @foreach($directorates as $d)<option value="{{ $d->id }}" @selected((int) old('directorate_id') === $d->id)>{{ $d->name }}</option>@endforeach</select></div>
                        <div><label for="location" class="form-label">Room or office</label><input id="location" name="location" maxlength="255" value="{{ old('location') }}" class="form-input"></div>
                    </div>
                </div>
            @endunless
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">{{ $asset->exists ? 'Save' : 'Add to the register' }}</button>
            <a href="{{ $asset->exists ? route('ict.assets.show', $asset) : route('ict.assets.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
