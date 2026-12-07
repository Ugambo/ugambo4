@php $new = ! $matter->exists; @endphp
<x-app-layout :title="$new ? 'Open a matter' : 'Edit '.$matter->number">
    <x-slot name="header">{{ $new ? 'Open a legal matter' : 'Edit '.$matter->number }}</x-slot>
    @include('legal.partials.nav')

    <form method="POST" action="{{ $new ? route('legal.matters.store') : route('legal.matters.update', $matter) }}" enctype="multipart/form-data" class="card mx-auto max-w-4xl"
          x-data="{ sides: @js($sideDefaults) }">@csrf
        @unless($new) @method('PUT') @endunless
        @if($audit)<input type="hidden" name="audit_case_id" value="{{ $audit->id }}">@endif
        @if($enforcement)<input type="hidden" name="enforcement_case_id" value="{{ $enforcement->id }}">@endif
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-3 [&>*]:min-w-0">
            @if($audit || $enforcement)
                <div class="rounded-md border border-gold-200 bg-gold-50 px-3 py-2 text-sm text-gold-900 sm:col-span-3">
                    On {{ $audit ? 'audit case' : 'enforcement case' }} <strong>{{ ($audit ?? $enforcement)->number }}</strong> referred by Tax Audit.
                    @error('audit_case_id')<p class="form-error">{{ $message }}</p>@enderror @error('enforcement_case_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            @endif
            <div><label for="kind" class="form-label">Kind</label>
                <select id="kind" name="kind" class="form-input" x-on:change="$refs.side.value = sides[$event.target.value]">@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind', $matter->kind?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="our_side" class="form-label">KTIRS's side</label>
                <select id="our_side" name="our_side" x-ref="side" class="form-input">@foreach($sides as $v => $l)<option value="{{ $v }}" @selected(old('our_side', $matter->our_side) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="directorate_id" class="form-label">Department concerned</label>
                <select id="directorate_id" name="directorate_id" class="form-input"><option value="">{{ ($audit || $enforcement) ? 'Tax Audit & Compliance' : 'None (the Service as a whole)' }}</option>
                    @foreach($directorates as $d)<option value="{{ $d->id }}" @selected((int) old('directorate_id', $matter->directorate_id) === $d->id)>{{ $d->name }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-gray-500">Its head can follow the matter.</p></div>
            <div class="sm:col-span-3"><label for="title" class="form-label">Title</label><input id="title" name="title" required maxlength="255" value="{{ old('title', $matter->title) }}" placeholder="e.g. KTIRS v. Bello Ventures Ltd" class="form-input">@error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="other_party" class="form-label">Other party</label><input id="other_party" name="other_party" required maxlength="255" value="{{ old('other_party', $matter->other_party) }}" class="form-input">@error('other_party')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="other_party_counsel" class="form-label">Their counsel</label><input id="other_party_counsel" name="other_party_counsel" maxlength="255" value="{{ old('other_party_counsel', $matter->other_party_counsel) }}" class="form-input"></div>
            <div><label for="tin" class="form-label">Their TIN (if a taxpayer)</label><input id="tin" name="tin" maxlength="30" value="{{ old('tin', $matter->tin) }}" class="form-input"></div>
            <div><label for="court" class="form-label">Court or tribunal</label><input id="court" name="court" required maxlength="150" list="courts" value="{{ old('court', $matter->court) }}" class="form-input">
                <datalist id="courts">@foreach($courts as $c)<option value="{{ $c }}">@endforeach</datalist>@error('court')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="suit_number" class="form-label">Suit or appeal number</label><input id="suit_number" name="suit_number" maxlength="100" value="{{ old('suit_number', $matter->suit_number) }}" placeholder="Once filed" class="form-input"></div>
            <div><label for="judge" class="form-label">Judge or chairman</label><input id="judge" name="judge" maxlength="150" value="{{ old('judge', $matter->judge) }}" class="form-input"></div>
            <div><label for="amount_claimed" class="form-label">Amount claimed (₦)</label><input id="amount_claimed" name="amount_claimed" type="number" step="0.01" min="0" value="{{ old('amount_claimed', $matter->amount_claimed) }}" class="form-input">@error('amount_claimed')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="external_counsel" class="form-label">External counsel (if briefed)</label><input id="external_counsel" name="external_counsel" maxlength="255" value="{{ old('external_counsel', $matter->external_counsel) }}" placeholder="Name and chambers" class="form-input"></div>
            <div><label for="fee_agreed" class="form-label">Fee agreed (₦)</label><input id="fee_agreed" name="fee_agreed" type="number" step="0.01" min="0" value="{{ old('fee_agreed', $matter->fee_agreed) }}" class="form-input"></div>
            <div class="sm:col-span-3"><label for="summary" class="form-label">Facts and what KTIRS wants</label><textarea id="summary" name="summary" rows="4" required maxlength="5000" class="form-input">{{ old('summary', $matter->summary) }}</textarea>@error('summary')<p class="form-error">{{ $message }}</p>@enderror</div>
            @if($new)
                <p class="text-sm font-semibold text-gray-700 sm:col-span-3">Counsel and court (you can do this later)</p>
                @if($manager)
                    <div><label for="counsel_id" class="form-label">Legal officer in charge</label>
                        <select id="counsel_id" name="counsel_id" class="form-input"><option value="">{{ auth()->user()->isEc() ? 'Not yet' : 'Me' }}</option>
                            @foreach($team as $p)@continue($p->is(auth()->user()))<option value="{{ $p->id }}" @selected((int) old('counsel_id') === $p->id)>{{ $p->name }}</option>@endforeach</select>
                        @error('counsel_id')<p class="form-error">{{ $message }}</p>@enderror</div>
                @endif
                <div><label for="filed_on" class="form-label">Filed on (if already filed)</label><input id="filed_on" name="filed_on" type="date" max="{{ today()->toDateString() }}" value="{{ old('filed_on') }}" class="form-input">@error('filed_on')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="first_hearing_on" class="form-label">Next date in court</label><input id="first_hearing_on" name="first_hearing_on" type="date" min="{{ today()->toDateString() }}" value="{{ old('first_hearing_on') }}" class="form-input">@error('first_hearing_on')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="first_business" class="form-label">For</label><input id="first_business" name="first_business" maxlength="150" list="business" value="{{ old('first_business', 'Mention') }}" class="form-input">
                    <datalist id="business">@foreach($business as $b)<option value="{{ $b }}">@endforeach</datalist></div>
                <div class="sm:col-span-3"><label for="attachments" class="form-label">Papers (writ, originating summons, notice of appeal, demand letters)</label>
                    <input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
            @endif
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">{{ $new ? 'Open the matter' : 'Save' }}</button>
            <a href="{{ $new ? route('legal.matters.index') : route('legal.matters.show', $matter) }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
