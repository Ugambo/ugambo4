<x-app-layout :title="$engagement->exists ? 'Change '.$engagement->number : 'Plan an audit'">
    <x-slot name="header">{{ $engagement->exists ? 'Change the plan for '.$engagement->number : 'Plan an audit' }}</x-slot>
    @include('internal-audit.partials.nav')

    <form method="POST" action="{{ $engagement->exists ? route('internal-audit.engagements.update', $engagement) : route('internal-audit.engagements.store') }}" class="card card-body max-w-3xl space-y-4 text-sm">@csrf
        @if($engagement->exists) @method('PUT') @endif
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="audit_programme_id" class="form-label">Programme</label>
                <select id="audit_programme_id" name="audit_programme_id" class="form-input"><option value="">None (a special audit outside the programme)</option>
                    @foreach($programmes as $p)<option value="{{ $p->id }}" @selected(old('audit_programme_id', $engagement->audit_programme_id) == $p->id)>{{ $p->year }}: {{ $p->title }} ({{ mb_strtolower($p->status->label()) }})</option>@endforeach</select>
                @error('audit_programme_id')<p class="form-error">{{ $message }}</p>@enderror
                @if($approvedNote)<p class="mt-1 text-xs text-gray-500">This programme is approved: the change is recorded on its trail.</p>@endif</div>
            <div><label for="kind" class="form-label">Kind of audit</label>
                <select id="kind" name="kind" required class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind', $engagement->kind?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
        </div>
        <div><label for="title" class="form-label">Title</label><input id="title" name="title" required maxlength="255" value="{{ old('title', $engagement->title) }}" placeholder="For example: Audit of imprest and cash advances" class="form-input">@error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="directorate_id" class="form-label">Unit to be audited</label>
            <select id="directorate_id" name="directorate_id" required class="form-input"><option value="">Choose…</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected(old('directorate_id', $engagement->directorate_id) == $u->id)>{{ $u->name }}</option>@endforeach</select>
            @error('directorate_id')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div><label for="quarter" class="form-label">Quarter</label>
                <select id="quarter" name="quarter" class="form-input"><option value="">Any time</option>@foreach([1, 2, 3, 4] as $q)<option value="{{ $q }}" @selected(old('quarter', $engagement->quarter) == $q)>Quarter {{ $q }}</option>@endforeach</select></div>
            <div><label for="starts_on" class="form-label">Planned start</label><input id="starts_on" name="starts_on" type="date" value="{{ old('starts_on', $engagement->starts_on?->toDateString()) }}" class="form-input">@error('starts_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="ends_on" class="form-label">Planned end of fieldwork</label><input id="ends_on" name="ends_on" type="date" value="{{ old('ends_on', $engagement->ends_on?->toDateString()) }}" class="form-input">@error('ends_on')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div><label for="objectives" class="form-label">Objectives and scope</label><textarea id="objectives" name="objectives" rows="5" required maxlength="5000" class="form-input">{{ old('objectives', $engagement->objectives) }}</textarea>@error('objectives')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="lead_id" class="form-label">Lead auditor</label>
                <select id="lead_id" name="lead_id" class="form-input"><option value="">Not yet chosen</option>@foreach($team as $t)<option value="{{ $t->id }}" @selected(old('lead_id', $engagement->lead_id) == $t->id)>{{ $t->name }}</option>@endforeach</select>
                @error('lead_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <fieldset><legend class="form-label">Team</legend>
                <div class="max-h-40 space-y-1 overflow-y-auto rounded border border-gray-200 p-2">
                    @php $picked = collect(old('team_ids', $engagement->team_ids ?? []))->map(fn ($i) => (int) $i); @endphp
                    @foreach($team as $t)<label class="flex items-center gap-2"><input type="checkbox" name="team_ids[]" value="{{ $t->id }}" @checked($picked->contains($t->id))> {{ $t->name }}</label>@endforeach
                </div>@error('team_ids')<p class="form-error">{{ $message }}</p>@enderror</fieldset>
        </div>
        <div class="flex flex-wrap gap-2">
            <button class="btn-primary">{{ $engagement->exists ? 'Save the plan' : 'Plan the audit' }}</button>
            <a href="{{ $engagement->exists ? route('internal-audit.engagements.show', $engagement) : ($engagement->programme ? route('internal-audit.programmes.show', $engagement->programme) : route('internal-audit.engagements.index')) }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
