<x-app-layout title="Record a registration">
    <x-slot name="header">Record a taxpayer registration</x-slot>
    @include('taxpayer-service.partials.nav')

    <form method="POST" action="{{ route('taxpayer-service.registrations.store') }}" enctype="multipart/form-data" class="card mx-auto max-w-3xl" x-data="{ done: {{ old('done_on_tms') ? 'true' : 'false' }} }">@csrf
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            <div class="sm:col-span-2 rounded-md bg-gray-50 p-3 text-sm">
                <p class="text-gray-600">Taxpayers are registered on TMS, which gives the TIN. Record here the papers received, so the registration can be followed up, or a registration already done on TMS.</p>
                <label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="done_on_tms" value="1" x-model="done" @checked(old('done_on_tms'))> Already registered on TMS: record it with its TIN</label>
            </div>
            <div x-show="done" x-cloak><label for="tin" class="form-label">TIN given by TMS</label><input id="tin" name="tin" maxlength="30" value="{{ old('tin') }}" class="form-input font-mono" :required="done">@error('tin')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div x-show="done" x-cloak><label for="registered_on" class="form-label">Registered on</label><input id="registered_on" name="registered_on" type="date" value="{{ old('registered_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input" :required="done">@error('registered_on')<p class="form-error">{{ $message }}</p>@enderror @error('issued_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div>@include('taxpayer-service.partials.office-select', ['label' => 'Received at'])</div>
            <div><label for="received_on" class="form-label">Received on</label><input id="received_on" name="received_on" type="date" required value="{{ old('received_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input">@error('received_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="type" class="form-label">Kind of taxpayer</label>
                <select id="type" name="type" class="form-input">@foreach($types as $v => $l)<option value="{{ $v }}" @selected(old('type') === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="tax_office_id" class="form-label">Tax office that will keep them</label>
                <select id="tax_office_id" name="tax_office_id" required class="form-input">@foreach($taxOffices as $o)<option value="{{ $o->id }}" @selected((int) old('tax_office_id') === $o->id)>{{ $o->name }}</option>@endforeach</select>
                @error('tax_office_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="name" class="form-label">Name (as registered)</label><input id="name" name="name" required maxlength="255" value="{{ old('name') }}" class="form-input">@error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="rc_number" class="form-label">RC, BN or MDA code (not for individuals)</label><input id="rc_number" name="rc_number" maxlength="30" value="{{ old('rc_number') }}" class="form-input">@error('rc_number')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="business_nature" class="form-label">Business or occupation</label><input id="business_nature" name="business_nature" maxlength="255" value="{{ old('business_nature') }}" class="form-input"></div>
            <div class="sm:col-span-2"><label for="address" class="form-label">Address</label><input id="address" name="address" required maxlength="255" value="{{ old('address') }}" class="form-input">@error('address')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="phone" class="form-label">Phone</label><input id="phone" name="phone" maxlength="30" value="{{ old('phone') }}" class="form-input"></div>
            <div><label for="email" class="form-label">Email</label><input id="email" name="email" type="email" maxlength="255" value="{{ old('email') }}" class="form-input">@error('email')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="contact_person" class="form-label">Contact person (for a business or MDA)</label><input id="contact_person" name="contact_person" maxlength="255" value="{{ old('contact_person') }}" class="form-input"></div>
            <div class="sm:col-span-2"><label for="papers" class="form-label">Papers <span class="text-gray-500">(registration form, ID, CAC papers, the TMS printout…)</span></label><input id="papers" name="papers[]" type="file" multiple class="form-input">
                @error('papers')<p class="form-error">{{ $message }}</p>@enderror @error('papers.*')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Record</button>
            <a href="{{ route('taxpayer-service.registrations.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
