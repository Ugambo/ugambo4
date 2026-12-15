<x-app-layout title="Raise an audit query">
    <x-slot name="header">Raise an audit query</x-slot>
    @include('internal-audit.partials.nav')

    <form method="POST" action="{{ route('internal-audit.queries.store') }}" enctype="multipart/form-data" class="card card-body max-w-3xl space-y-4 text-sm"
          x-data="{ unit: @jsv((string) old('directorate_id', $engagement?->directorate_id)) }">@csrf
        @if($engagement)
            <input type="hidden" name="audit_engagement_id" value="{{ $engagement->id }}">
            <p class="rounded bg-gray-50 p-3">On audit <a href="{{ route('internal-audit.engagements.show', $engagement) }}" class="font-mono text-brand-700 hover:underline">{{ $engagement->number }}</a>: {{ $engagement->title }}</p>
        @endif
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="directorate_id" class="form-label">Department or unit queried</label>
                <select id="directorate_id" name="directorate_id" required x-model="unit" class="form-input"><option value="">Choose…</option>
                    @foreach($units as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select>
                @error('directorate_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="addressed_to" class="form-label">Addressed to</label>
                <select id="addressed_to" name="addressed_to" class="form-input"><option value="">The head of the department or unit</option>
                    @foreach($officers as $o)<option value="{{ $o->id }}" x-bind:hidden="unit != '{{ $o->directorate_id }}'" @selected(old('addressed_to') == $o->id)>{{ $o->name }}@if($o->designation) ({{ $o->designation }})@endif</option>@endforeach</select>
                @error('addressed_to')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div><label for="subject" class="form-label">Subject</label><input id="subject" name="subject" required maxlength="255" value="{{ old('subject') }}" class="form-input">@error('subject')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="details" class="form-label">The query</label><textarea id="details" name="details" rows="8" required maxlength="10000" class="form-input" placeholder="What was observed, and what the department must explain or produce">{{ old('details') }}</textarea>@error('details')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="days" class="form-label">Working days to reply</label><input id="days" name="days" type="number" min="1" max="60" value="{{ old('days', $days) }}" class="form-input">@error('days')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="attachments" class="form-label">Papers (optional)</label><input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <p class="text-xs text-gray-500">The officer and the head of the department are told at once, and reminded if the reply is late.</p>
        <div class="flex flex-wrap gap-2"><button class="btn-primary">Issue the query</button>
            <a href="{{ $engagement ? route('internal-audit.engagements.show', $engagement) : route('internal-audit.queries.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
