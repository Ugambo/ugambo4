@push('head') @vite('resources/js/editor.js') @endpush
<x-app-layout :title="$release->exists ? 'Edit '.$release->number : 'Draft a press release'">
    <x-slot name="header">{{ $release->exists ? 'Edit '.$release->number : 'Draft a press release' }}</x-slot>
    @include('pr.nav')

    <form method="POST" action="{{ $release->exists ? route('pr.releases.update', $release) : route('pr.releases.store') }}" class="mx-auto max-w-4xl space-y-5">
        @csrf
        @if($release->exists) @method('PUT') @endif
        @if($from)
            <input type="hidden" name="request_id" value="{{ $from->id }}">
            <div class="rounded-md bg-sky-50 p-3 text-sm text-sky-900">Answers request <span class="font-mono">{{ $from->number }}</span> from {{ $from->requester?->name }} ({{ $from->directorate?->name }}): {{ $from->subject }}</div>
        @endif
        @if($release->decision_note && $release->status?->value === 'returned')
            <div class="rounded-md bg-gold-50 p-3 text-sm text-gold-900"><span class="font-medium">Returned for changes:</span> {{ $release->decision_note }}</div>
        @endif

        <div class="card card-body space-y-4">
            <x-form.input name="title" label="Headline" :value="$release->title" maxlength="255" required />
            <div>
                <label for="body" class="form-label">Text<span class="text-red-600"> *</span></label>
                <input id="body" type="hidden" name="body" value="{{ old('body', $release->body) }}">
                <trix-editor input="body" class="trix-content form-input min-h-[18rem] bg-white"></trix-editor>
                <p class="form-help">Start with the place and date, e.g. "Katsina, 15 January 2027:". "- ENDS -", the signature and the contact line are added when it is printed.</p>
                @error('body')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-form.input name="embargo_until" type="datetime-local" label="Embargo until (optional)" :value="$release->embargo_until?->format('Y-m-d\TH:i')" help="Leave empty for immediate release." />
                <x-form.select name="campaign_id" label="Part of a campaign (optional)" :options="$campaigns->mapWithKeys(fn ($c) => [$c->id => $c->number.': '.$c->title])->all()" :value="$release->campaign_id" placeholder="None" />
            </div>
        </div>

        <div class="flex gap-2">
            <button class="btn-primary">Save draft</button>
            <a href="{{ $release->exists ? route('pr.releases.show', $release) : route('pr.releases.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
