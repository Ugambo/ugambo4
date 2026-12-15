<x-app-layout title="Ask for data">
    <x-slot name="header">{{ $officer ? 'New request for data' : 'Ask Planning, Research & Statistics for data' }}</x-slot>
    @include('planning.nav')

    <form method="POST" action="{{ route('planning.requests.store') }}" enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-5" x-data="{ src: @jsv((string) old('source', 'internal')) }">
        @csrf
        @if($officer)
            <div class="card card-body space-y-2 text-sm">
                <p class="font-semibold">Who is asking</p>
                <label class="flex items-center gap-2"><input type="radio" name="source" value="internal" x-model="src"> A unit of the Service (you, for your unit)</label>
                <label class="flex items-center gap-2"><input type="radio" name="source" value="external" x-model="src"> A body outside the Service (logged from its letter)</label>
                <div x-show="src === 'external'" x-cloak class="grid grid-cols-1 gap-3 pt-2 sm:grid-cols-2">
                    <x-form.input name="organisation" label="Organisation" maxlength="200" placeholder="e.g. State Ministry of Budget and Economic Planning" class="sm:col-span-2" />
                    <x-form.input name="requester_name" label="Name and title" maxlength="150" />
                    <x-form.input name="contact" label="Phone or email" maxlength="150" />
                </div>
            </div>
        @endif
        <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-form.input name="subject" label="Data asked for" maxlength="255" required class="sm:col-span-2" placeholder="e.g. PAYE collections by local government area, 2024–2026" />
            <div class="sm:col-span-2">
                <label for="details" class="form-label">Details <span class="text-red-600">*</span></label>
                <textarea id="details" name="details" rows="5" required maxlength="10000" class="form-input" placeholder="Periods, breakdown, format">{{ old('details') }}</textarea>
                @error('details')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <x-form.input name="purpose" label="What it is for" maxlength="300" class="sm:col-span-2" />
            <x-form.input name="needed_by" type="date" label="Needed by" :min="today()->toDateString()" help="Left blank: {{ \App\Models\Setting::get('data_request_days', 5) }} working days." />
            <div>
                <label for="attachments" class="form-label">Letter or papers</label>
                <input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">
                @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="flex gap-2"><button class="btn-primary">Send</button><a href="{{ route('planning.requests.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
