@php $editing = $supplier->exists; @endphp
<x-app-layout :title="$editing ? 'Edit '.$supplier->name : 'Add a supplier'">
    <x-slot name="header">{{ $editing ? 'Edit '.$supplier->name : 'Add a supplier' }}</x-slot>
    @include('procurement.partials.nav')

    <form method="POST" action="{{ $editing ? route('procurement.suppliers.update', $supplier) : route('procurement.suppliers.store') }}" enctype="multipart/form-data" class="card card-body max-w-3xl space-y-4 text-sm">@csrf
        @if($editing)@method('PUT')@endif
        <div><label for="name" class="form-label">Name</label><input id="name" name="name" required maxlength="255" value="{{ old('name', $supplier->name) }}" class="form-input">@error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="registration_number" class="form-label">CAC registration (RC or BN number)</label><input id="registration_number" name="registration_number" maxlength="40" value="{{ old('registration_number', $supplier->registration_number) }}" class="form-input">@error('registration_number')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="tin" class="form-label">TIN</label><input id="tin" name="tin" maxlength="30" value="{{ old('tin', $supplier->tin) }}" class="form-input">@error('tin')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <fieldset><legend class="form-label">Supplies</legend>
            <div class="flex flex-wrap gap-4">@foreach($kinds as $v => $l)<label class="flex items-center gap-2"><input type="checkbox" name="categories[]" value="{{ $v }}" @checked(in_array($v, old('categories', $supplier->categories ?? []), true))> {{ $l }}</label>@endforeach</div>
            @error('categories')<p class="form-error">{{ $message }}</p>@enderror</fieldset>
        <div><label for="address" class="form-label">Address</label><textarea id="address" name="address" rows="2" maxlength="1000" class="form-input">{{ old('address', $supplier->address) }}</textarea></div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div><label for="contact_person" class="form-label">Contact person</label><input id="contact_person" name="contact_person" maxlength="255" value="{{ old('contact_person', $supplier->contact_person) }}" class="form-input"></div>
            <div><label for="phone" class="form-label">Phone</label><input id="phone" name="phone" maxlength="40" value="{{ old('phone', $supplier->phone) }}" class="form-input"></div>
            <div><label for="email" class="form-label">Email</label><input id="email" name="email" type="email" maxlength="255" value="{{ old('email', $supplier->email) }}" class="form-input">@error('email')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="bank_name" class="form-label">Bank</label><input id="bank_name" name="bank_name" maxlength="255" value="{{ old('bank_name', $supplier->bank_name) }}" class="form-input"></div>
            <div><label for="bank_account" class="form-label">Account number</label><input id="bank_account" name="bank_account" inputmode="numeric" maxlength="20" value="{{ old('bank_account', $supplier->bank_account) }}" class="form-input">@error('bank_account')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div><label for="notes" class="form-label">Notes</label><textarea id="notes" name="notes" rows="2" maxlength="2000" class="form-input">{{ old('notes', $supplier->notes) }}</textarea></div>
        <div><label for="attachments" class="form-label">Papers: CAC certificate, tax clearance, pension and ITF compliance</label><input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="flex flex-wrap gap-2"><button class="btn-primary">Save</button><a href="{{ $editing ? route('procurement.suppliers.show', $supplier) : route('procurement.suppliers.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
