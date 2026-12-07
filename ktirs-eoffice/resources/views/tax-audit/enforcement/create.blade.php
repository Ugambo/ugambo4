<x-app-layout title="Record a compliance visit">
    <x-slot name="header">Record a compliance visit</x-slot>
    @include('tax-audit.partials.nav')

    <form method="POST" action="{{ route('tax-audit.enforcement.store') }}" enctype="multipart/form-data" class="card card-body grid max-w-3xl grid-cols-1 gap-4 sm:grid-cols-2">@csrf
        <div class="sm:col-span-2"><label for="business_name" class="form-label">Business or person visited</label><input id="business_name" name="business_name" required maxlength="200" value="{{ old('business_name') }}" class="form-input">@error('business_name')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="tin" class="form-label">TIN (if any)</label><input id="tin" name="tin" maxlength="30" value="{{ old('tin') }}" class="form-input"></div>
        <div><label for="phone" class="form-label">Phone</label><input id="phone" name="phone" maxlength="30" value="{{ old('phone') }}" class="form-input"></div>
        <div class="sm:col-span-2"><label for="address" class="form-label">Address</label><input id="address" name="address" required maxlength="255" value="{{ old('address') }}" class="form-input">@error('address')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="revenue_centre_id" class="form-label">Tax office</label><select id="revenue_centre_id" name="revenue_centre_id" class="form-input"><option value="">—</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) old('revenue_centre_id') === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div><label for="finding" class="form-label">What was found</label><select id="finding" name="finding" required class="form-input">@foreach($findings as $v => $l)<option value="{{ $v }}" @selected(old('finding') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="visited_on" class="form-label">Visited on</label><input id="visited_on" name="visited_on" type="date" required max="{{ today()->toDateString() }}" value="{{ old('visited_on', today()->toDateString()) }}" class="form-input">@error('visited_on')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="follow_up_on" class="form-label">Follow up by</label><input id="follow_up_on" name="follow_up_on" type="date" value="{{ old('follow_up_on', today()->addDays(14)->toDateString()) }}" class="form-input">@error('follow_up_on')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="officer_id" class="form-label">Officer responsible</label><select id="officer_id" name="officer_id" class="form-input"><option value="">Me</option>@foreach($officers as $u)<option value="{{ $u->id }}" @selected((int) old('officer_id') === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label for="visit_note" class="form-label">What happened at the visit</label><textarea id="visit_note" name="visit_note" rows="3" maxlength="1000" class="form-input">{{ old('visit_note') }}</textarea></div>
        <div class="sm:col-span-2"><label for="attachments" class="form-label">Photos or papers (optional)</label><input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="sm:col-span-2 flex gap-2"><button class="btn-primary">Save</button><a href="{{ route('tax-audit.enforcement.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
