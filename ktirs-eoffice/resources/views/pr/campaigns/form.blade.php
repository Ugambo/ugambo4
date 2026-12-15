<x-app-layout :title="$campaign->exists ? 'Edit '.$campaign->number : 'Plan a campaign'">
    <x-slot name="header">{{ $campaign->exists ? 'Edit '.$campaign->number : 'Plan a publicity campaign' }}</x-slot>
    @include('pr.nav')
    @php $chosen = old('channels', $campaign->channels ?? []); @endphp

    <form method="POST" action="{{ $campaign->exists ? route('pr.campaigns.update', $campaign) : route('pr.campaigns.store') }}" class="mx-auto max-w-3xl space-y-5">
        @csrf
        @if($campaign->exists) @method('PUT') @endif
        @if($from)
            <input type="hidden" name="request_id" value="{{ $from->id }}">
            <div class="rounded-md bg-sky-50 p-3 text-sm text-sky-900">Answers request <span class="font-mono">{{ $from->number }}</span> from {{ $from->requester?->name }}: {{ $from->subject }}</div>
        @endif
        @if($campaign->decision_note && $campaign->status?->value === 'returned')
            <div class="rounded-md bg-gold-50 p-3 text-sm text-gold-900"><span class="font-medium">Returned for changes:</span> {{ $campaign->decision_note }}</div>
        @endif

        <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-form.input name="title" label="Title" :value="$campaign->title" maxlength="255" required class="sm:col-span-2" placeholder="e.g. Pay your Personal Income Tax before 31 March" />
            <div class="sm:col-span-2">
                <label for="objective" class="form-label">What it should achieve, and the message<span class="text-red-600"> *</span></label>
                <textarea id="objective" name="objective" rows="5" required maxlength="10000" class="form-input">{{ old('objective', $campaign->objective) }}</textarea>
                @error('objective')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <x-form.input name="audience" label="Who it is for" :value="$campaign->audience" maxlength="300" class="sm:col-span-2" placeholder="e.g. Market traders in Katsina, Funtua and Daura" />
            <x-form.input name="starts_on" type="date" label="Starts" :value="$campaign->starts_on?->toDateString()" required />
            <x-form.input name="ends_on" type="date" label="Ends" :value="$campaign->ends_on?->toDateString()" required />
            <x-form.input name="budget" type="number" step="0.01" min="0" label="Estimated cost (₦, optional)" :value="$campaign->budget" />
            <fieldset class="sm:col-span-2">
                <legend class="form-label">Channels<span class="text-red-600"> *</span></legend>
                <div class="mt-1 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach($channels as $v => $l)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="channels[]" value="{{ $v }}" @checked(in_array($v, $chosen, true)) class="rounded border-gray-300 text-brand-700"> {{ $l }}</label>
                    @endforeach
                </div>
                @error('channels')<p class="form-error">{{ $message }}</p>@enderror
            </fieldset>
        </div>
        <p class="text-sm text-gray-600">After saving, add the adverts, jingles, posts and events to the publication calendar, then send the campaign to the Executive Chairman for approval.</p>
        <div class="flex gap-2"><button class="btn-primary">Save</button><a href="{{ $campaign->exists ? route('pr.campaigns.show', $campaign) : route('pr.campaigns.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
