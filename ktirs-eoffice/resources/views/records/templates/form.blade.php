@push('head') @vite('resources/js/editor.js') @endpush
<x-app-layout :title="$template->exists ? 'Edit template' : 'New template'">
    <x-slot name="header">{{ $template->exists ? 'Edit template' : 'New template' }}</x-slot>

    <form method="POST" action="{{ $template->exists ? route('records.templates.update', $template) : route('records.templates.store') }}" class="mx-auto max-w-4xl space-y-5"
          x-data="{ type: @jsv(old('document_type', $template->document_type?->value ?? 'memo')) }">
        @csrf
        @if($template->exists) @method('PUT') @endif

        <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-form.input name="name" label="Name" :value="$template->name" maxlength="150" required class="sm:col-span-2" placeholder="e.g. Acknowledgment of a taxpayer's letter" />
            <div>
                <label for="document_type" class="form-label">For</label>
                <select id="document_type" name="document_type" x-model="type" class="form-input">
                    @foreach($types as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="directorate_id" class="form-label">Offered to</label>
                <select id="directorate_id" name="directorate_id" class="form-input">
                    @if($keepsAll)<option value="">Every office</option>@endif
                    @foreach($directorates as $d)<option value="{{ $d->id }}" @selected((int) old('directorate_id', $template->directorate_id) === $d->id)>{{ $d->name }} only</option>@endforeach
                </select>
                @error('directorate_id')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <x-form.input name="description" label="Short description (optional)" :value="$template->description" maxlength="300" class="sm:col-span-2" />
            <div class="sm:col-span-2">
                <x-form.checkbox name="is_active" label="Offered to staff" :checked="$template->exists ? $template->is_active : true" />
            </div>
        </div>

        <div class="card card-body space-y-4">
            <x-form.input name="subject" label="Subject" :value="$template->subject" maxlength="250" required />
            <div x-show="type === 'outgoing'" x-cloak>
                <x-form.input name="salutation" label="Salutation" :value="$template->meta['salutation'] ?? ''" maxlength="100" placeholder="Dear Sir/Madam," />
            </div>
            <div>
                <label for="body" class="form-label">Text</label>
                <input id="body" type="hidden" name="body" value="{{ old('body', $template->body) }}">
                <trix-editor input="body" class="trix-content form-input min-h-[16rem] bg-white"></trix-editor>
                @error('body')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div class="rounded-md bg-gray-50 p-3 text-sm">
                <p class="font-medium">Filled in for the writer</p>
                <dl class="mt-1 grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-2">
                    @foreach($fields as $field => $meaning)<div><dt class="inline font-mono text-xs text-brand-800">{{ $field }}</dt> <dd class="inline text-gray-600">{{ $meaning }}</dd></div>@endforeach
                </dl>
                <p class="mt-2 text-gray-600">Write anything the writer must complete in double square brackets, e.g. <span class="font-mono text-xs">[[name of company]]</span>. A document cannot be sent while one is left.</p>
            </div>
        </div>

        <div class="flex gap-2">
            <button class="btn-primary">Save template</button>
            <a href="{{ route('records.templates.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
