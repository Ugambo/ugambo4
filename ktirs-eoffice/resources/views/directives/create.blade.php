<x-app-layout title="New directive">
    <x-slot name="header">New directive</x-slot>
    @include('directives.nav')

    <form method="POST" action="{{ route('directives.store') }}" enctype="multipart/form-data" class="card max-w-3xl space-y-4 p-6">
        @csrf
        @if($issuers->count() > 1)
            <div>
                <label class="form-label">Issued by</label>
                <div class="mt-1 flex flex-wrap gap-2 text-sm">
                    @foreach($issuers as $i)
                        <a href="{{ route('directives.create', ['as' => $i->id]) }}" @class(['rounded-full border px-3 py-1', 'border-brand-700 bg-brand-700 text-white' => $i->is($issuer), 'border-gray-300' => ! $i->is($issuer)])>{{ $i->name }}{{ $i->is(auth()->user()) ? ' (myself)' : '' }}</a>
                    @endforeach
                </div>
                <p class="form-help">As a P.A. or acting officer you issue in your principal's name; the record shows you entered it.</p>
            </div>
        @endif
        <input type="hidden" name="issued_by" value="{{ $issuer->id }}">
        @if($documentId)<input type="hidden" name="document_id" value="{{ $documentId }}">@endif

        <div>
            <label class="form-label">To</label>
            <x-picker name="to" :options="$options" :selected="old('to', [])" multiple placeholder="Type a name, designation or department…" />
            <p class="form-help">Officers under {{ $issuer->name }}. Each answers for their own part.</p>
            @error('to')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div><label for="subject" class="form-label">Subject</label><input id="subject" name="subject" value="{{ old('subject') }}" maxlength="200" required class="form-input">@error('subject')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="instruction" class="form-label">Instruction</label><textarea id="instruction" name="instruction" rows="7" maxlength="10000" required class="form-input">{{ old('instruction') }}</textarea>@error('instruction')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="urgency" class="form-label">Urgency</label>
                <select id="urgency" name="urgency" class="form-input">@foreach($urgencies as $v => $l)<option value="{{ $v }}" @selected(old('urgency', 'normal') === $v)>{{ $l }}</option>@endforeach</select>
                <p class="form-help">Very urgent ones also go by text message to those who asked for alerts.</p>
            </div>
            <div>
                <label for="due_on" class="form-label">Due</label>
                <input id="due_on" type="date" name="due_on" value="{{ old('due_on', $due['normal']) }}" min="{{ today()->toDateString() }}" required class="form-input">
                <p class="form-help">Usually {{ \Carbon\Carbon::parse($due['normal'])->format('j M') }}; {{ \Carbon\Carbon::parse($due['urgent'])->format('j M') }} if urgent.</p>
                @error('due_on')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </div>
        <div>
            <label for="papers" class="form-label">Papers (optional)</label>
            <input id="papers" type="file" name="papers[]" multiple class="form-input">
            @error('papers')<p class="form-error">{{ $message }}</p>@enderror @error('papers.*')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div class="flex gap-2"><button class="btn-primary">Issue the directive</button><a href="{{ route('directives.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
