<x-app-layout title="Log an incoming letter">
    <x-slot name="header">Log an incoming letter</x-slot>

    <form method="POST" action="{{ route('incoming.store') }}" enctype="multipart/form-data" class="mx-auto max-w-4xl space-y-6"
          x-data="{ cameraPages: 0, chosen: [], conf: @js((bool) old('is_confidential')) }"
          @change="if ($event.target.name === 'is_confidential') conf = $event.target.checked">
        @csrf

        @if($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
                <p class="font-semibold">Please correct the following:</p>
                <ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">The letter</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-4">
                <div class="sm:col-span-4">
                    <label for="external_party" class="form-label">From (organisation or person) <span class="text-red-600">*</span></label>
                    <input id="external_party" name="external_party" list="senders" value="{{ old('external_party') }}" required maxlength="200" class="form-input" placeholder="e.g. Federal Inland Revenue Service, Katsina office">
                    <datalist id="senders">@foreach($senders as $s)<option value="{{ $s }}">@endforeach</datalist>
                    @error('external_party')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <x-form.input name="sender_name" label="Signed by / contact person" class="sm:col-span-2" />
                <x-form.input name="sender_contact" label="Sender's phone or email" class="sm:col-span-2" />
                <x-form.input name="sender_address" label="Sender's address" class="sm:col-span-4" />
                <x-form.input name="external_reference" label="Their reference" class="sm:col-span-2" />
                <x-form.input name="external_date" label="Date on the letter" type="date" :max="now()->toDateString()" class="sm:col-span-2" />
                <x-form.input name="in_reply_to" label="In reply to our letter (our reference)" class="sm:col-span-4"
                              help="If the letter quotes one of our references (after 'Your ref.'), type it: the reply is linked to our letter and the office waiting for it is told." />
                <x-form.input name="subject" label="Subject" required class="sm:col-span-4" help="As written on the letter." />
                <div class="sm:col-span-4">
                    <label for="summary" class="form-label">Summary (optional)</label>
                    <textarea id="summary" name="summary" rows="3" maxlength="5000" class="form-input" placeholder="One or two lines on what the letter asks for, so it can be read at a glance.">{{ old('summary') }}</textarea>
                    @error('summary')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <x-form.input name="enclosures" label="Enclosures" placeholder="e.g. 2 cheques, 1 CD, bound report" class="sm:col-span-2" />
                <x-form.select name="urgency" label="Urgency" :options="$urgencies" value="normal" required />
                <div class="flex items-end pb-2">
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_confidential" value="1" @checked(old('is_confidential')) class="rounded border-gray-300"> Confidential</label>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Receipt</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-form.input name="received_at" label="Date and time received" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" required />
                <x-form.select name="received_via" label="How it came" :options="$methods" value="hand" required />
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Scanned letter</h2><span class="text-xs text-gray-500">PDF, JPG or PNG · up to {{ $maxUploadMb }} MB each</span></div>
            <div class="card-body space-y-3">
                <div>
                    <label for="scans" class="form-label">Scan or photos of every page <span class="text-red-600">*</span></label>
                    <input id="scans" name="scans[]" type="file" multiple accept="application/pdf,image/jpeg,image/png" class="mt-1 block w-full text-sm"
                           @change="chosen = Array.from($event.target.files).map(f => f.name)">
                    <p class="form-help">Choose the scanner's PDF, or several photos at once (in page order).</p>
                </div>
                <template x-for="i in cameraPages" :key="i">
                    <div class="flex items-center gap-2 rounded-md border border-dashed border-gray-300 p-2">
                        <span class="text-xs font-medium text-gray-600" x-text="'Camera page ' + i"></span>
                        <input name="scans[]" type="file" accept="image/*" capture="environment" class="block w-full text-sm">
                    </div>
                </template>
                <button type="button" class="btn-secondary btn-sm" @click="cameraPages++"><x-icon name="plus" class="h-4 w-4" /> Add a page from the camera</button>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="combine_photos" value="1" checked class="mt-0.5 rounded border-gray-300">
                    <span>Put photographed pages together into one PDF <span class="block text-xs text-gray-500">Recommended. Photos are straightened and reduced in size; PDF scans are kept as they are.</span></span>
                </label>
                @error('scans')<p class="form-error">{{ $message }}</p>@enderror
                @foreach($errors->get('scans.*') as $messages)<p class="form-error">{{ $messages[0] }}</p>@endforeach
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Send to</h2></div>
            <div class="card-body space-y-4">
                <div>
                    <label class="form-label">First recipient <span class="text-red-600">*</span></label>
                    <x-picker name="to_user_id" :options="$people" :selected="old('to_user_id', $defaultTo?->id)" />
                    <p class="form-help">Usually the Executive Chairman, or the Director the letter is addressed to. They minute it onward from there.</p>
                    @error('to_user_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="form-label">Copy (optional)</label>
                    <x-picker name="cc_ids" :options="$people" :selected="old('cc_ids', [])" multiple />
                </div>
                <div>
                    <label for="minute" class="form-label">Minute (optional)</label>
                    <textarea id="minute" name="minute" rows="2" maxlength="2000" class="form-input" placeholder="e.g. Received by hand from the FIRS dispatch rider. Original kept in the office file.">{{ old('minute') }}</textarea>
                </div>
                <div>
                    <label class="form-label">File (optional now)</label>
                    <x-file-picker name="file_id" :selected="old('file_id') ? \App\Models\OfficeFile::find(old('file_id')) : null" confidential-when="conf" />
                    <p class="form-help">If you know the file it belongs in, choose it now. Otherwise it must be filed before it is closed.</p>
                    @error('file_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <button class="btn-primary">Log and send</button>
            <a href="{{ route('incoming.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
