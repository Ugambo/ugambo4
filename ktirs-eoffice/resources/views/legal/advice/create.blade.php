<x-app-layout title="Ask Legal for advice">
    <x-slot name="header">Ask Legal Services for advice</x-slot>
    @include('legal.partials.nav')

    <form method="POST" action="{{ route('legal.advice.store') }}" enctype="multipart/form-data" class="card mx-auto max-w-3xl">@csrf
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            <div><label for="kind" class="form-label">What you need</label>
                <select id="kind" name="kind" class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind', request('kind')) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div class="flex items-end"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="urgent" value="1" @checked(old('urgent')) class="rounded border-gray-300"> Urgent (a deadline, a court date, a signing)</label></div>
            <div class="sm:col-span-2"><label for="subject" class="form-label">Subject</label><input id="subject" name="subject" required maxlength="255" value="{{ old('subject') }}" placeholder="e.g. Draft agreement with a revenue consultant" class="form-input">@error('subject')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="details" class="form-label">The facts and the question for Legal</label><textarea id="details" name="details" rows="7" required maxlength="10000" class="form-input">{{ old('details') }}</textarea>@error('details')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="attachments" class="form-label">Papers (the draft, the letter, the correspondence)</label>
                <input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
            <p class="text-xs text-gray-500 sm:col-span-2">Legal advice is confidential: only you, the head of your department or unit, and Legal Services can read this request and the advice.</p>
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Send to Legal Services</button>
            <a href="{{ route('legal.advice.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
