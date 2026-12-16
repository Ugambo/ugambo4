<x-app-layout :title="$risk->exists ? 'Change '.$risk->number : 'Record a risk'">
    <x-slot name="header">{{ $risk->exists ? 'Change risk '.$risk->number : 'Record a risk' }}</x-slot>
    @include('internal-audit.partials.nav')

    <form method="POST" action="{{ $risk->exists ? route('internal-audit.risks.update', $risk) : route('internal-audit.risks.store') }}" class="card card-body max-w-3xl space-y-4 text-sm">@csrf
        @if($risk->exists) @method('PUT') @endif
        <div><label for="title" class="form-label">Risk</label><input id="title" name="title" required maxlength="255" value="{{ old('title', $risk->title) }}" placeholder="For example: Revenue collected at area offices not banked the same day" class="form-input">@error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="description" class="form-label">What could happen, why, and what it would cost the Service</label><textarea id="description" name="description" rows="4" required maxlength="5000" class="form-input">{{ old('description', $risk->description) }}</textarea>@error('description')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="category" class="form-label">Kind of risk</label>
                <select id="category" name="category" required class="form-input"><option value="">Choose…</option>@foreach($categories as $v => $l)<option value="{{ $v }}" @selected(old('category', $risk->category?->value) === $v)>{{ $l }}</option>@endforeach</select>@error('category')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="directorate_id" class="form-label">Department or unit</label>
                <select id="directorate_id" name="directorate_id" required class="form-input"><option value="">Choose…</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected(old('directorate_id', $risk->directorate_id) == $u->id)>{{ $u->name }}</option>@endforeach</select>@error('directorate_id')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div><label for="owner_id" class="form-label">Owner (optional)</label>
            <x-picker name="owner_id" id="owner_id" :options="$officers" :selected="old('owner_id', $risk->owner_id)" placeholder="Leave empty for the head of the department" />
            <p class="form-help">The officer who answers for the risk. If left empty, the head of the department is the owner.</p>@error('owner_id')<p class="form-error">{{ $message }}</p>@enderror</div>

        <fieldset class="rounded-lg border border-gray-200 p-3"><legend class="px-1 font-medium">Rating before controls (inherent risk)</legend>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">@include('internal-audit.risks.partials.ratings', ['l' => $risk->likelihood, 'i' => $risk->impact])</div>
            <p class="form-help mt-2">The score is likelihood × impact: 1–4 low, 5–9 medium, 10–15 high, 16–25 critical. High and critical risks are reviewed more often.</p>
        </fieldset>

        <div><label for="controls" class="form-label">Controls in place (optional)</label><textarea id="controls" name="controls" rows="3" maxlength="5000" class="form-input">{{ old('controls', $risk->controls) }}</textarea></div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="control_rating" class="form-label">How well they work</label>
                <select id="control_rating" name="control_rating" class="form-input"><option value="">Not yet assessed</option>@foreach($ratings as $v => $l)<option value="{{ $v }}" @selected(old('control_rating', $risk->control_rating) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="target_on" class="form-label">Mitigation due by (optional)</label><input id="target_on" name="target_on" type="date" value="{{ old('target_on', $risk->target_on?->toDateString()) }}" class="form-input">@error('target_on')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div><label for="mitigation" class="form-label">Mitigation agreed or recommended (optional)</label><textarea id="mitigation" name="mitigation" rows="3" maxlength="5000" class="form-input">{{ old('mitigation', $risk->mitigation) }}</textarea></div>

        <fieldset class="rounded-lg border border-gray-200 p-3"><legend class="px-1 font-medium">Rating once the controls work (residual risk, optional)</legend>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">@include('internal-audit.risks.partials.ratings', ['prefix' => 'residual_', 'l' => $risk->residual_likelihood, 'i' => $risk->residual_impact, 'optional' => true])</div>
        </fieldset>

        @unless($risk->exists)<p class="text-xs text-gray-500">The owner and the head of the department are told, and can report on the risk from its page.</p>@endunless
        <div class="flex flex-wrap gap-2"><button class="btn-primary">{{ $risk->exists ? 'Save' : 'Record the risk' }}</button>
            <a href="{{ $risk->exists ? route('internal-audit.risks.show', $risk) : route('internal-audit.risks.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
