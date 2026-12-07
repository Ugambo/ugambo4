@php $new = ! $agreement->exists; @endphp
<x-app-layout :title="$new ? 'Register an agreement' : 'Edit '.$agreement->number">
    <x-slot name="header">{{ $new ? 'Register an agreement' : 'Edit '.$agreement->number }}</x-slot>
    @include('legal.partials.nav')

    <form method="POST" action="{{ $new ? route('legal.agreements.store') : route('legal.agreements.update', $agreement) }}" enctype="multipart/form-data" class="card mx-auto max-w-4xl">@csrf
        @unless($new) @method('PUT') @endunless
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-3 [&>*]:min-w-0">
            <div class="sm:col-span-2"><label for="title" class="form-label">Title</label><input id="title" name="title" required maxlength="255" value="{{ old('title', $agreement->title) }}" placeholder="e.g. Supply of computers and printers" class="form-input">@error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="kind" class="form-label">Kind</label>
                <select id="kind" name="kind" class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind', $agreement->kind?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label for="counterparty" class="form-label">With (the other party)</label><input id="counterparty" name="counterparty" required maxlength="255" value="{{ old('counterparty', $agreement->counterparty) }}" class="form-input">@error('counterparty')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="directorate_id" class="form-label">Department responsible</label>
                <select id="directorate_id" name="directorate_id" class="form-input"><option value="">—</option>
                    @foreach($directorates as $d)<option value="{{ $d->id }}" @selected((int) old('directorate_id', $agreement->directorate_id) === $d->id)>{{ $d->name }}</option>@endforeach</select></div>
            <div><label for="value" class="form-label">Value (₦)</label><input id="value" name="value" type="number" step="0.01" min="0" value="{{ old('value', $agreement->value) }}" class="form-input"></div>
            <div><label for="signed_on" class="form-label">Signed on</label><input id="signed_on" name="signed_on" type="date" max="{{ today()->toDateString() }}" value="{{ old('signed_on', $agreement->signed_on?->toDateString()) }}" class="form-input">@error('signed_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="starts_on" class="form-label">Starts</label><input id="starts_on" name="starts_on" type="date" value="{{ old('starts_on', $agreement->starts_on?->toDateString()) }}" class="form-input"></div>
            @if($new)
                <div><label for="ends_on" class="form-label">Ends (blank if open-ended)</label><input id="ends_on" name="ends_on" type="date" value="{{ old('ends_on') }}" class="form-input">@error('ends_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            @endif
            <div class="sm:col-span-2"><label for="legal_advice_request_id" class="form-label">Reviewed by Legal on (optional)</label>
                <select id="legal_advice_request_id" name="legal_advice_request_id" class="form-input"><option value="">—</option>
                    @foreach($reviews as $r)<option value="{{ $r->id }}" @selected((int) old('legal_advice_request_id', $agreement->legal_advice_request_id) === $r->id)>{{ $r->number }} — {{ $r->subject }}</option>@endforeach</select></div>
            <div class="sm:col-span-3"><label for="notes" class="form-label">Notes (key terms, guarantees, who signed)</label><textarea id="notes" name="notes" rows="3" maxlength="5000" class="form-input">{{ old('notes', $agreement->notes) }}</textarea></div>
            @if($new)
                <div class="sm:col-span-3"><label for="attachments" class="form-label">The signed copy and any schedules</label>
                    <input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
            @else
                <p class="text-xs text-gray-500 sm:col-span-3">To change the end date, record a renewal or extension on the agreement.</p>
            @endif
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">{{ $new ? 'Register' : 'Save' }}</button>
            <a href="{{ $new ? route('legal.agreements.index') : route('legal.agreements.show', $agreement) }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
