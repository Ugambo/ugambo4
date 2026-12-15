<x-app-layout title="Ask Public Relations">
    <x-slot name="header">Ask Public Relations</x-slot>
    @include('pr.nav')

    <form method="POST" action="{{ route('pr.requests.store') }}" enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-5">@csrf
        <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-form.select name="kind" label="What do you need?" :options="$kinds" required />
            <x-form.input name="needed_by" type="date" label="Needed by (optional)" :min="today()->toDateString()" />
            <x-form.input name="subject" label="Subject" maxlength="255" required class="sm:col-span-2" placeholder="e.g. Coverage of the tax payers' forum at Daura" />
            <div class="sm:col-span-2">
                <label for="details" class="form-label">Details<span class="text-red-600"> *</span></label>
                <textarea id="details" name="details" rows="7" required maxlength="10000" class="form-input" placeholder="What it is about, the message, who it is for, dates, venue and contact person">{{ old('details') }}</textarea>
                @error('details')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <label for="attachments" class="form-label">Papers (optional)</label>
                <input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">
                <p class="form-help">A draft text, programme of the event, photos.</p>
                @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </div>
        <p class="text-sm text-gray-600">Public Relations is told at once. You can follow the request here; the head of your department can see it too.</p>
        <div class="flex gap-2"><button class="btn-primary">Send to Public Relations</button><a href="{{ route('pr.requests.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
