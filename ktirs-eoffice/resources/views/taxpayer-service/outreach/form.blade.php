<x-app-layout :title="$event->exists ? 'Edit outreach' : 'Record outreach'">
    <x-slot name="header">{{ $event->exists ? 'Edit outreach' : 'Record outreach' }}</x-slot>
    @include('taxpayer-service.partials.nav')

    <form method="POST" action="{{ $event->exists ? route('taxpayer-service.outreach.update', $event) : route('taxpayer-service.outreach.store') }}" class="card mx-auto max-w-3xl">@csrf
        @if($event->exists)@method('PUT')@endif
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            <div class="sm:col-span-2"><label for="title" class="form-label">Activity</label><input id="title" name="title" required maxlength="255" value="{{ old('title', $event->title) }}" placeholder="e.g. PAYE workshop for employers" class="form-input">@error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="kind" class="form-label">Kind</label>
                <select id="kind" name="kind" class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind', $event->kind?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="held_on" class="form-label">Held on</label><input id="held_on" name="held_on" type="date" required value="{{ old('held_on', $event->held_on?->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input">@error('held_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="place" class="form-label">Place or medium</label><input id="place" name="place" required maxlength="255" value="{{ old('place', $event->place) }}" placeholder="e.g. Central Market, or the station's name" class="form-input">@error('place')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="audience" class="form-label">Audience</label><input id="audience" name="audience" maxlength="255" value="{{ old('audience', $event->audience) }}" placeholder="e.g. traders, employers, transporters" class="form-input"></div>
            <div><label for="attendance" class="form-label">People reached</label><input id="attendance" name="attendance" type="number" min="0" value="{{ old('attendance', $event->attendance) }}" class="form-input"><p class="mt-1 text-xs text-gray-500">Attendance, or an estimate for a broadcast or campaign.</p>@error('attendance')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div>@include('taxpayer-service.partials.office-select', ['current' => $event->exists ? (string) $event->revenue_centre_id : null])</div>
            <div class="sm:col-span-2"><label for="notes" class="form-label">Notes (topics, partners, follow-up)</label><textarea id="notes" name="notes" rows="3" maxlength="5000" class="form-input">{{ old('notes', $event->notes) }}</textarea></div>
        </div>
        <div class="flex flex-wrap gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Save</button>
            <a href="{{ route('taxpayer-service.outreach.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
    @if($event->exists && $isManager)
        <form method="POST" action="{{ route('taxpayer-service.outreach.destroy', $event) }}" class="mx-auto mt-4 max-w-3xl text-right" onsubmit="return confirm('Delete this outreach record?')">@csrf @method('DELETE')
            <button class="btn-secondary btn-sm">Delete the record</button>
        </form>
    @endif
</x-app-layout>
