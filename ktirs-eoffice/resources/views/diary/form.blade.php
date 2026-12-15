@php
    $editing = $entry->exists;
    $kind = old('kind', $entry->kind);
    $until = $editing && $entry->isAway() ? $entry->ends_at->copy()->subDay()->toDateString() : null;
@endphp
<x-app-layout :title="$editing ? 'Change: '.$entry->title : 'Add to the diary'">
    <x-slot name="header">{{ $editing ? 'Change an engagement' : 'Add to the diary' }} · {{ \App\Support\Office::label($office) }}</x-slot>
    @include('diary.partials.nav')

    <form method="POST" action="{{ $editing ? route('diary.entries.update', $entry) : route('diary.store') }}" class="card max-w-3xl space-y-4 p-5" x-data="{ kind: @jsv($kind) }">
        @csrf @if($editing) @method('PUT') @endif
        @if($errors->has('starts_at'))
            <div class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="alert">
                <p>{{ $errors->first('starts_at') }}</p>
                <label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="anyway" value="1" class="rounded border-gray-300"> Book it anyway</label>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="kind" class="form-label">What it is</label>
                <select id="kind" name="kind" x-model="kind" class="form-input">
                    @foreach($kinds as $k => $l)<option value="{{ $k }}" @selected($kind === $k)>{{ $l }}</option>@endforeach
                </select></div>
            <div><label for="title" class="form-label">Title</label>
                <input id="title" name="title" required maxlength="200" value="{{ old('title', $entry->title) }}" class="form-input" placeholder="e.g. Courtesy visit by the Chairman, Traders Association">
                @error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div><label for="date" class="form-label"><span x-text="kind === 'away' ? 'First day' : 'Date'">Date</span></label>
                <input id="date" type="date" name="date" required value="{{ old('date', $date->toDateString()) }}" class="form-input">
                @error('date')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div x-show="kind !== 'away'"><label for="from" class="form-label">From</label>
                <input id="from" type="time" name="from" value="{{ old('from', $editing && ! $entry->isAway() ? $entry->starts_at->format('H:i') : '10:00') }}" class="form-input" :required="kind !== 'away'">
                @error('from')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div x-show="kind !== 'away'"><label for="to" class="form-label">To</label>
                <input id="to" type="time" name="to" value="{{ old('to', $editing && ! $entry->isAway() ? $entry->ends_at->format('H:i') : '10:30') }}" class="form-input" :required="kind !== 'away'">
                @error('to')<p class="form-error">{{ $message }}</p>@enderror @error('ends_at')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div x-show="kind === 'away'" x-cloak><label for="until" class="form-label">Last day</label>
                <input id="until" type="date" name="until" value="{{ old('until', $until) }}" class="form-input">
                <p class="mt-1 text-xs text-gray-500">Leave empty for one day.</p>
                @error('until')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="location" class="form-label"><span x-text="kind === 'away' ? 'Where (travel)' : 'Venue'">Venue</span></label>
                <input id="location" name="location" maxlength="200" value="{{ old('location', $entry->location) }}" class="form-input" placeholder="e.g. EC's office, Conference room, Abuja"></div>
            <div><label for="with_whom" class="form-label">With whom (visitor or organisation)</label>
                <input id="with_whom" name="with_whom" maxlength="200" value="{{ old('with_whom', $entry->with_whom) }}" class="form-input"></div>
            <div><label for="contact" class="form-label">Their contact (phone or e-mail)</label>
                <input id="contact" name="contact" maxlength="100" value="{{ old('contact', $entry->contact) }}" class="form-input"></div>
            <div><label for="reference" class="form-label">Letter or memo it relates to (reference)</label>
                <input id="reference" name="reference" maxlength="100" value="{{ old('reference', $entry->document?->reference) }}" class="form-input font-mono" placeholder="e.g. the invitation letter">
                @error('reference')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>

        <div><label class="form-label">Staff also attending</label>
            <x-picker name="attendees" :options="$userOptions" :selected="old('attendees', $entry->exists ? $entry->attendees->pluck('id')->all() : [])" multiple />
            <p class="mt-1 text-xs text-gray-500">They are told now, and again if it moves or is cancelled.</p></div>

        <div><label for="notes" class="form-label">Notes for the office</label>
            <textarea id="notes" name="notes" rows="3" maxlength="2000" class="form-input">{{ old('notes', $entry->notes) }}</textarea>
            <p class="mt-1 text-xs text-gray-500">Printed on the day's programme. Those invited do not see the notes.</p></div>

        <div class="flex flex-wrap gap-2">
            <button class="btn-primary">{{ $editing ? 'Save' : 'Add to the diary' }}</button>
            <a href="{{ $editing ? route('diary.entries.show', $entry) : route('diary.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
