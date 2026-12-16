<x-app-layout :title="$case ? 'Change '.$case->number : 'Open an intelligence case'">
    <x-slot name="header">{{ $case ? 'Change case '.$case->number : 'Open an intelligence case' }}</x-slot>
    @include('intelligence.nav')

    @if($tip)
        <section class="card mb-5 border-l-4 border-gold-400 p-4 text-sm">
            <p class="font-semibold">From information {{ $tip->number }}</p>
            <p class="mt-1"><strong>{{ $tip->subject }}</strong>{{ $tip->about ? ' (about '.$tip->about.')' : '' }}</p>
            <p class="mt-1 whitespace-pre-line text-gray-700">{{ $tip->details }}</p>
            <p class="mt-1 text-xs text-gray-500">Given by {{ $tip->reporter->name }}{{ $tip->hide_name ? ' (asked that their name be kept from the investigators)' : '' }} on {{ $tip->created_at->format('j M Y') }}.</p>
        </section>
    @endif

    <form method="POST" action="{{ $case ? route('intelligence.cases.update', $case) : route('intelligence.cases.store') }}" enctype="multipart/form-data" class="card space-y-5 p-6">
        @csrf
        @if($case) @method('PUT') @endif
        @if($tip)<input type="hidden" name="tip_id" value="{{ $tip->id }}">@endif

        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div>
                <label for="kind" class="form-label">Kind of case</label>
                <select id="kind" name="kind" class="form-input" required>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind', $case?->kind) === $v)>{{ $l }}</option>@endforeach</select>
                @error('kind')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div class="md:col-span-2">
                <label for="title" class="form-label">Title</label>
                <input id="title" name="title" value="{{ old('title', $case?->title ?? $tip?->subject) }}" maxlength="200" required class="form-input">
                @error('title')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </div>

        <div>
            <label for="summary" class="form-label">What is known and what is to be found out</label>
            <textarea id="summary" name="summary" rows="5" maxlength="10000" required class="form-input">{{ old('summary', $case?->summary ?? $tip?->details) }}</textarea>
            @error('summary')<p class="form-error">{{ $message }}</p>@enderror
        </div>

        <fieldset class="rounded-md border border-gray-200 p-4">
            <legend class="px-1 text-sm font-semibold">Who or what it is about</legend>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div><label for="subject_name" class="form-label">Person</label><input id="subject_name" name="subject_name" value="{{ old('subject_name', $case?->subject_name ?? $tip?->about) }}" maxlength="200" class="form-input"></div>
                <div><label for="subject_org" class="form-label">Business or organisation</label><input id="subject_org" name="subject_org" value="{{ old('subject_org', $case?->subject_org) }}" maxlength="200" class="form-input"></div>
                <div><label for="subject_tin" class="form-label">TIN</label><input id="subject_tin" name="subject_tin" value="{{ old('subject_tin', $case?->subject_tin) }}" maxlength="40" class="form-input"></div>
            </div>
            <div class="mt-4">
                <label class="form-label" for="subject_user_id_pick">A member of staff (if the case is about one)</label>
                <x-picker name="subject_user_id" id="subject_user_id_pick" :options="$staff" :selected="old('subject_user_id', $case?->subject_user_id)" />
                <p class="form-help">They will never see this case, even if later given access by mistake.</p>
                @error('subject_user_id')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div class="mt-4"><label for="source" class="form-label">Source (optional)</label><input id="source" name="source" value="{{ old('source', $case?->source ?? ($tip ? 'Information '.$tip->number : '')) }}" maxlength="500" class="form-input"></div>
        </fieldset>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
            <div>
                <label for="classification" class="form-label">Marking</label>
                <select id="classification" name="classification" class="form-input" required>
                    @foreach($classifications as $v => $l)<option value="{{ $v }}" @selected(old('classification', $case?->classification->value ?? 'confidential') === $v)>{{ $l }}</option>@endforeach
                </select>
                @error('classification')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="risk" class="form-label">Risk</label>
                <select id="risk" name="risk" class="form-input">@foreach($risks as $v => $l)<option value="{{ $v }}" @selected(old('risk', $case?->risk ?? 'medium') === $v)>{{ $l }}</option>@endforeach</select>
            </div>
            <div>
                <label for="urgency" class="form-label">Urgency</label>
                <select id="urgency" name="urgency" class="form-input">@foreach($urgencies as $v => $l)<option value="{{ $v }}" @selected(old('urgency', $case?->urgency->value ?? 'normal') === $v)>{{ $l }}</option>@endforeach</select>
            </div>
            <div>
                <label for="target_on" class="form-label">Target date</label>
                <input id="target_on" type="date" name="target_on" value="{{ old('target_on', $case?->target_on?->toDateString() ?? $defaultTarget) }}" class="form-input">
                @error('target_on')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </div>
        <ul class="space-y-1 rounded-md bg-gray-50 p-3 text-xs text-gray-600">
            @foreach($classifications as $v => $l)<li><strong>{{ $l }}:</strong> {{ $classHelp[$v] }}</li>@endforeach
        </ul>

        @unless($case)
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label class="form-label" for="lead_pick">Lead officer</label>
                    <x-picker name="lead_id" id="lead_pick" :options="$officers" :selected="old('lead_id', $defaultLead)" placeholder="Type an officer's name…" />
                    @error('lead_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="papers" class="form-label">Papers (optional)</label>
                    <input id="papers" type="file" name="papers[]" multiple class="form-input">
                    <p class="form-help">Kept only in this case. They are never read into the e-Office search.</p>
                    @error('papers')<p class="form-error">{{ $message }}</p>@enderror @error('papers.*')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        @endunless

        <div class="flex gap-2">
            <button class="btn-primary">{{ $case ? 'Save' : 'Open the case' }}</button>
            <a href="{{ $case ? route('intelligence.cases.show', $case) : route('intelligence.cases.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
