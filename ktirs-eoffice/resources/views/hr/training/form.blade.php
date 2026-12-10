@php $editing = $programme->exists; @endphp
<x-app-layout :title="$editing ? 'Change '.$programme->title : 'Add a programme'">
    <x-slot name="header">{{ $editing ? $programme->title : 'Add a programme to the '.$plan->year.' plan' }}</x-slot>
    @include('hr.training.nav')

    <form method="POST" action="{{ $editing ? route('hr.training.programmes.update', $programme) : route('hr.training.programmes.store') }}" class="card card-body max-w-3xl space-y-4 text-sm">@csrf
        @if($editing) @method('PUT') @else <input type="hidden" name="training_plan_id" value="{{ $plan->id }}"> @endif
        @if(! $editing && $plan->status->value === 'approved')
            <p class="rounded-md border border-gold-300 bg-gold-50 px-3 py-2 text-gold-900">The {{ $plan->year }} plan is already approved: this programme opens for nominations at once, and the Executive Chairman is told it was added.</p>
        @endif
        <div><label for="title" class="form-label">Title</label><input id="title" name="title" required maxlength="200" value="{{ old('title', $programme->title) }}" class="form-input">@error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div><label for="kind" class="form-label">Kind</label>
                <select id="kind" name="kind" required class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind', $programme->kind?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="provider" class="form-label">Provider</label><input id="provider" name="provider" maxlength="200" value="{{ old('provider', $programme->provider) }}" placeholder="Who runs it (blank if in-house)" class="form-input"></div>
            <div><label for="starts_on" class="form-label">Starts</label><input id="starts_on" name="starts_on" type="date" required value="{{ old('starts_on', $programme->starts_on?->toDateString()) }}" class="form-input">@error('starts_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="ends_on" class="form-label">Ends</label><input id="ends_on" name="ends_on" type="date" required value="{{ old('ends_on', $programme->ends_on?->toDateString()) }}" class="form-input">@error('ends_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="venue" class="form-label">Venue</label><input id="venue" name="venue" maxlength="200" value="{{ old('venue', $programme->venue) }}" class="form-input"></div>
            <div><label for="target" class="form-label">For</label><input id="target" name="target" maxlength="200" value="{{ old('target', $programme->target) }}" placeholder="For example: Tax officers on GL 08–12" class="form-input"></div>
            <div><label for="places" class="form-label">Places</label><input id="places" name="places" type="number" min="1" max="500" value="{{ old('places', $programme->places) }}" class="form-input">@error('places')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="cost_per_head" class="form-label">Cost per head (₦)</label><input id="cost_per_head" name="cost_per_head" type="number" min="0" step="0.01" value="{{ old('cost_per_head', $programme->cost_per_head) }}" class="form-input">@error('cost_per_head')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="coordinator_id" class="form-label">HR coordinator</label>
                <select id="coordinator_id" name="coordinator_id" class="form-input"><option value="">—</option>@foreach($coordinators as $c)<option value="{{ $c->id }}" @selected((int) old('coordinator_id', $programme->coordinator_id) === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        </div>
        <div><label for="objectives" class="form-label">What it covers</label><textarea id="objectives" name="objectives" rows="4" maxlength="3000" class="form-input">{{ old('objectives', $programme->objectives) }}</textarea></div>
        <div class="flex gap-2"><button class="btn-primary">{{ $editing ? 'Save' : 'Add to the plan' }}</button>
            <a href="{{ $editing ? route('hr.training.programmes.show', $programme) : route('hr.training.index', ['year' => $plan->year]) }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
