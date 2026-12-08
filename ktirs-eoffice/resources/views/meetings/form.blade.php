<x-app-layout :title="$meeting->exists ? 'Edit meeting' : 'Call a meeting'">
    <x-slot name="header">{{ $meeting->exists ? 'Edit '.$meeting->number : 'Call a meeting' }}</x-slot>
    @include('meetings.partials.nav')

    <form method="POST" action="{{ $meeting->exists ? route('meetings.update', $meeting) : route('meetings.store') }}" class="card max-w-2xl space-y-4 p-6">
        @csrf @if($meeting->exists) @method('PUT') @endif
        @unless($meeting->exists)
            <div><label for="committee_id" class="form-label">Committee</label>
                <select id="committee_id" name="committee_id" class="form-input" required>
                    @foreach($committees as $c)<option value="{{ $c->id }}" @selected((int) old('committee_id', $meeting->committee_id) === $c->id)>{{ $c->name }}</option>@endforeach
                </select>
                <p class="form-help">Everyone on the committee is put on the list. Others can be invited afterwards.</p>
                @error('committee_id')<p class="form-error">{{ $message }}</p>@enderror</div>
        @endunless
        <div><label for="title" class="form-label">Title (optional)</label>
            <input id="title" name="title" maxlength="255" value="{{ old('title', $meeting->title) }}" placeholder="e.g. 4th Executive Management Committee meeting of {{ now()->year }}" class="form-input">
            @error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="starts_at" class="form-label">Date and time</label>
                <input id="starts_at" name="starts_at" type="datetime-local" required value="{{ old('starts_at', $meeting->starts_at?->format('Y-m-d\TH:i')) }}" class="form-input">
                @error('starts_at')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="venue" class="form-label">Venue</label>
                <input id="venue" name="venue" required maxlength="200" value="{{ old('venue', $meeting->venue) }}" placeholder="e.g. EC's conference room" class="form-input">
                @error('venue')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        @if($meeting->exists && $meeting->status === \App\Enums\MeetingStatus::Called)
            <p class="rounded-md bg-gold-50 p-3 text-sm text-gold-900">The notice has been sent. If the date, time or venue changes, everyone on the list is told.</p>
        @endif
        <div class="flex gap-2"><button class="btn-primary">{{ $meeting->exists ? 'Save' : 'Prepare the meeting' }}</button>
            <a href="{{ $meeting->exists ? route('meetings.show', $meeting) : route('meetings.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
