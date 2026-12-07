<x-app-layout :title="$licence->exists ? 'Edit '.$licence->name : 'Add a licence'">
    <x-slot name="header">{{ $licence->exists ? 'Edit '.$licence->name : 'Add a licence, subscription or contract' }}</x-slot>
    @include('ict.partials.nav')

    <form method="POST" action="{{ $licence->exists ? route('ict.licences.update', $licence) : route('ict.licences.store') }}" class="card mx-auto max-w-3xl">@csrf
        @if($licence->exists)@method('PUT')@endif
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            <div class="sm:col-span-2"><label for="name" class="form-label">Name</label><input id="name" name="name" required maxlength="255" value="{{ old('name', $licence->name) }}" placeholder="e.g. Microsoft 365 Business, ktirs.gov.ng domain" class="form-input">@error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="kind" class="form-label">Kind</label>
                <select id="kind" name="kind" class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind', $licence->kind?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="vendor" class="form-label">Vendor or provider</label><input id="vendor" name="vendor" maxlength="255" value="{{ old('vendor', $licence->vendor) }}" class="form-input"></div>
            <div><label for="reference" class="form-label">Contract, order or account number</label><input id="reference" name="reference" maxlength="100" value="{{ old('reference', $licence->reference) }}" class="form-input">
                <p class="mt-1 text-xs text-gray-500">Never the licence key or a password.</p></div>
            <div><label for="seats" class="form-label">Seats or users</label><input id="seats" name="seats" type="number" min="1" value="{{ old('seats', $licence->seats) }}" class="form-input"></div>
            <div><label for="starts_on" class="form-label">Current period from</label><input id="starts_on" name="starts_on" type="date" value="{{ old('starts_on', $licence->starts_on?->toDateString()) }}" class="form-input"></div>
            <div><label for="expires_on" class="form-label">Expires on</label><input id="expires_on" name="expires_on" type="date" required value="{{ old('expires_on', $licence->expires_on?->toDateString()) }}" class="form-input">@error('expires_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="cost" class="form-label">Cost for the period (₦)</label><input id="cost" name="cost" type="number" step="0.01" min="0" value="{{ old('cost', $licence->cost) }}" class="form-input"></div>
            <div><label for="responsible_id" class="form-label">Officer responsible</label>
                <select id="responsible_id" name="responsible_id" class="form-input"><option value="">—</option>
                    @foreach($team as $p)<option value="{{ $p->id }}" @selected((int) old('responsible_id', $licence->responsible_id) === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label for="notes" class="form-label">Notes</label><textarea id="notes" name="notes" rows="2" maxlength="2000" class="form-input">{{ old('notes', $licence->notes) }}</textarea></div>
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Save</button>
            <a href="{{ $licence->exists ? route('ict.licences.show', $licence) : route('ict.licences.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
