<x-app-layout title="Report an incident">
    <x-slot name="header">Report a security incident</x-slot>
    @include('security.nav')

    <form method="POST" action="{{ route('security.incidents.store') }}" enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-5">@csrf
        <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-form.select name="kind" label="What happened" :options="$kinds" required />
            <x-form.select name="severity" label="How serious" :options="$severities" value="medium" required help="High or critical tells the Executive Chairman at once." />
            <x-form.input name="occurred_at" type="datetime-local" label="When" :value="now()->format('Y-m-d\TH:i')" :max="now()->format('Y-m-d\TH:i')" required />
            <x-form.input name="location" label="Where" maxlength="200" required placeholder="e.g. Car park, Block B ground floor" />
            <div class="sm:col-span-2">
                <label for="description" class="form-label">What happened<span class="text-red-600"> *</span></label>
                <textarea id="description" name="description" rows="6" required maxlength="10000" class="form-input">{{ old('description') }}</textarea>
                @error('description')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div><label for="persons_involved" class="form-label">People involved or who saw it</label><textarea id="persons_involved" name="persons_involved" rows="3" maxlength="2000" class="form-input">{{ old('persons_involved') }}</textarea></div>
            <div><label for="property_involved" class="form-label">Property involved</label><textarea id="property_involved" name="property_involved" rows="3" maxlength="2000" class="form-input">{{ old('property_involved') }}</textarea></div>
            <div class="sm:col-span-2">
                <label for="attachments" class="form-label">Photos or papers (optional)</label>
                <input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">
                @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </div>
        <p class="text-sm text-gray-600">Security is told at once. In an emergency, call the security post as well.</p>
        <div class="flex gap-2"><button class="btn-primary">Report</button><a href="{{ route('security.incidents.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
