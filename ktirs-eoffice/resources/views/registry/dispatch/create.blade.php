<x-app-layout title="Enter a letter for dispatch">
    <x-slot name="header">Enter a letter produced outside the e-Office</x-slot>

    <form method="POST" action="{{ route('dispatch.store') }}" enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-6">
        @csrf
        <p class="text-sm text-gray-600">For letters typed and signed on paper. Letters written in the e-Office reach this register by themselves once approved: their author or signatory presses "Send for dispatch".</p>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">The letter</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-form.input name="reference" label="Reference on the letter" required />
                <x-form.input name="letter_date" label="Date of the letter" type="date" :max="now()->toDateString()" required />
                <x-form.input name="subject" label="Subject" required class="sm:col-span-2" />
                <div>
                    <label for="directorate_id" class="form-label">From directorate</label>
                    <select id="directorate_id" name="directorate_id" class="form-input">
                        <option value="">Office of the EC / none</option>
                        @foreach($directorates as $d)<option value="{{ $d->id }}" @selected(old('directorate_id') == $d->id)>{{ $d->name }}</option>@endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Addressee</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-form.input name="addressee_name" label="Name / title" />
                <x-form.input name="addressee_organisation" label="Organisation" />
                <div class="sm:col-span-2">
                    <label for="addressee_address" class="form-label">Address</label>
                    <textarea id="addressee_address" name="addressee_address" rows="2" maxlength="500" class="form-input">{{ old('addressee_address') }}</textarea>
                </div>
                <x-form.input name="addressee_email" label="Email" type="email" />
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Signed copy</h2><span class="text-xs text-gray-500">PDF, JPG or PNG · up to {{ $maxUploadMb }} MB</span></div>
            <div class="card-body space-y-3">
                <input name="signed_copy[]" type="file" multiple accept="application/pdf,image/jpeg,image/png" class="block w-full text-sm" required>
                @error('signed_copy')<p class="form-error">{{ $message }}</p>@enderror
                @foreach($errors->get('signed_copy.*') as $m)<p class="form-error">{{ $m[0] }}</p>@endforeach
                <div>
                    <label for="notes" class="form-label">Notes (optional)</label>
                    <textarea id="notes" name="notes" rows="2" maxlength="1000" class="form-input">{{ old('notes') }}</textarea>
                </div>
            </div>
        </div>

        <div class="flex gap-2">
            <button class="btn-primary">Enter in the register</button>
            <a href="{{ route('dispatch.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
