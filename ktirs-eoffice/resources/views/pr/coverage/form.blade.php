<x-app-layout :title="$story->exists ? 'Edit story' : 'Record a story'">
    <x-slot name="header">{{ $story->exists ? 'Edit story' : 'Record media coverage' }}</x-slot>
    @include('pr.nav')

    <form method="POST" action="{{ $story->exists ? route('pr.coverage.update', $story) : route('pr.coverage.store') }}" enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-5">
        @csrf
        @if($story->exists) @method('PUT') @endif
        <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-form.input name="published_on" type="date" label="Published or aired" :value="$story->published_on?->toDateString()" :max="today()->toDateString()" required />
            <x-form.select name="medium" label="Medium" :options="$media" :value="$story->medium" required />
            <x-form.input name="outlet" label="Outlet" :value="$story->outlet" maxlength="200" required placeholder="e.g. Daily Trust, Radio Katsina" class="sm:col-span-2" />
            <x-form.input name="headline" label="Headline or topic" :value="$story->headline" maxlength="255" required class="sm:col-span-2" />
            <x-form.input name="url" type="url" label="Link (optional)" :value="$story->url" maxlength="500" class="sm:col-span-2" />
            <div class="sm:col-span-2">
                <label for="summary" class="form-label">What it says</label>
                <textarea id="summary" name="summary" rows="5" maxlength="10000" class="form-input">{{ old('summary', $story->summary) }}</textarea>
            </div>
            <x-form.select name="tone" label="Tone towards KTIRS" :options="$tones" :value="$story->tone" required />
            <div class="flex items-end pb-2"><x-form.checkbox name="needs_response" label="Needs a response from KTIRS" :checked="$story->exists ? $story->response_status !== null : false" help="A rejoinder, a correction or a call to the outlet." /></div>
            <x-form.select name="press_release_id" label="Following a press release" :options="$releases->mapWithKeys(fn ($r) => [$r->id => $r->number.': '.\Illuminate\Support\Str::limit($r->title, 50)])->all()" :value="$story->press_release_id" placeholder="None" />
            <x-form.select name="campaign_id" label="Part of a campaign" :options="$campaigns->mapWithKeys(fn ($c) => [$c->id => $c->number.': '.\Illuminate\Support\Str::limit($c->title, 50)])->all()" :value="$story->campaign_id" placeholder="None" />
            <div class="sm:col-span-2">
                <label for="attachments" class="form-label">Clipping, screenshot or recording</label>
                <input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">
                @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </div>
        <p class="text-sm text-gray-600">A negative story, or one needing a response, is sent at once to the head of Public Relations and the Executive Chairman.</p>
        <div class="flex gap-2"><button class="btn-primary">Save</button><a href="{{ $story->exists ? route('pr.coverage.show', $story) : route('pr.coverage.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
