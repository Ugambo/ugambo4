<x-app-layout title="New service desk case">
    <x-slot name="header">New service desk case</x-slot>
    @include('taxpayer-service.partials.nav')

    <form method="POST" action="{{ route('taxpayer-service.cases.store') }}" class="card mx-auto max-w-3xl" x-data="{ answered: {{ old('resolved_now') ? 'true' : 'false' }} }">@csrf
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            <div>@include('taxpayer-service.partials.office-select')</div>
            <div><label for="received_at" class="form-label">Received</label><input id="received_at" name="received_at" type="datetime-local" required value="{{ old('received_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->addMinutes(5)->format('Y-m-d\TH:i') }}" class="form-input">@error('received_at')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="channel" class="form-label">How</label>
                <select id="channel" name="channel" class="form-input">@foreach($channels as $v => $l)<option value="{{ $v }}" @selected(old('channel') === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="category" class="form-label">About</label>
                <select id="category" name="category" class="form-input">@foreach($categories as $v => $l)<option value="{{ $v }}" @selected(old('category') === $v)>{{ $l }}</option>@endforeach</select></div>

            <div><label for="contact_name" class="form-label">Taxpayer or caller's name</label><input id="contact_name" name="contact_name" required maxlength="255" value="{{ old('contact_name') }}" class="form-input">@error('contact_name')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="tin" class="form-label">TIN (if they have one)</label><input id="tin" name="tin" maxlength="30" value="{{ old('tin') }}" class="form-input"><p class="mt-1 text-xs text-gray-500">Links the case to the taxpayer on the register.</p></div>
            <div><label for="contact_phone" class="form-label">Phone</label><input id="contact_phone" name="contact_phone" maxlength="30" value="{{ old('contact_phone') }}" class="form-input"></div>
            <div><label for="contact_email" class="form-label">Email</label><input id="contact_email" name="contact_email" type="email" maxlength="255" value="{{ old('contact_email') }}" class="form-input">@error('contact_email')<p class="form-error">{{ $message }}</p>@enderror</div>

            <div class="sm:col-span-2"><label for="subject" class="form-label">Subject</label><input id="subject" name="subject" required maxlength="255" value="{{ old('subject') }}" class="form-input">@error('subject')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="details" class="form-label">What they asked or complained about</label><textarea id="details" name="details" rows="4" required maxlength="5000" class="form-input">{{ old('details') }}</textarea>@error('details')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="urgent" value="1" @checked(old('urgent')) class="rounded border-gray-300"> Urgent (due the next working day)</label></div>

            <div class="sm:col-span-2 rounded-md border border-gray-200 p-3">
                <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="resolved_now" value="1" x-model="answered" class="rounded border-gray-300"> Answered at the desk</label>
                <div x-show="answered" x-cloak class="mt-2"><label for="resolution" class="form-label">What the taxpayer was told</label><textarea id="resolution" name="resolution" rows="2" maxlength="5000" class="form-input">{{ old('resolution') }}</textarea>@error('resolution')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div x-show="! answered" class="mt-2"><label for="assigned_to" class="form-label">Assign to (leave empty to keep it yourself)</label>
                    <select id="assigned_to" name="assigned_to" class="form-input"><option value="">Me</option>
                        @foreach($people as $p)<option value="{{ $p->id }}" @selected((int) old('assigned_to') === $p->id)>{{ $p->name }}{{ $p->designation ? ' — '.$p->designation : '' }}</option>@endforeach</select>
                    @error('assigned_to')<p class="form-error">{{ $message }}</p>@enderror</div>
            </div>
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Open the case</button>
            <a href="{{ route('taxpayer-service.cases.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
