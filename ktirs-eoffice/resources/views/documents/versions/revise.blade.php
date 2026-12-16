@push('head') @vite('resources/js/editor.js') @endpush
<x-app-layout :title="'Revise · '.$document->displayReference()">
    <x-slot name="header">Revise {{ $document->displayReference() }}</x-slot>

    <div class="mb-4 rounded-md border border-gold-300 bg-gold-50 px-4 py-3 text-sm text-gold-900">
        It was returned to you. Correct it here, then pass it on again from the document page. The text as it stood is kept in the
        history, so everyone who handled it can see what changed.
    </div>

    <form method="POST" action="{{ route('documents.revise.update', $document) }}" enctype="multipart/form-data" class="card card-body space-y-4">
        @csrf @method('PUT')
        <div>
            <label for="subject" class="form-label">Subject</label>
            <input id="subject" name="subject" required maxlength="255" value="{{ old('subject', $document->subject) }}" class="form-input">
            @error('subject')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="body" class="form-label">Content</label>
            <input id="body" type="hidden" name="body" value="{{ old('body', $document->body) }}">
            <trix-editor input="body" class="trix-content form-input min-h-[14rem] bg-white"></trix-editor>
            @error('body')<p class="form-error">{{ $message }}</p>@enderror
            @if($document->type->hasItems())<p class="form-help">The items and amounts stay as sent. If they must change, say so in the note; the officer who returned it can reject it so that a new one is raised.</p>@endif
        </div>
        <div>
            <label for="attachments" class="form-label">Further papers (optional)</label>
            <input id="attachments" type="file" name="attachments[]" multiple class="form-input">
            @error('attachments')<p class="form-error">{{ $message }}</p>@enderror
            @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
            @if($document->attachments->isNotEmpty())<p class="form-help">Already attached: {{ $document->attachments->pluck('original_name')->join(', ') }}</p>@endif
        </div>
        <div>
            <label for="note" class="form-label">What you changed and why</label>
            <textarea id="note" name="note" rows="2" required maxlength="2000" class="form-input" placeholder="e.g. Corrected the dates in paragraph 2 as asked">{{ old('note') }}</textarea>
            @error('note')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div class="flex gap-2">
            <button class="btn-primary">Save the revision</button>
            <a href="{{ route('documents.show', $document) }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
