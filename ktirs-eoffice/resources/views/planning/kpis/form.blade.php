<x-app-layout :title="$kpi->exists ? 'Change '.$kpi->code : 'New indicator'">
    <x-slot name="header">{{ $kpi->exists ? 'Change '.$kpi->code : 'New key performance indicator' }}</x-slot>
    @include('planning.nav')

    <form method="POST" action="{{ $kpi->exists ? route('planning.kpis.update', $kpi) : route('planning.kpis.store') }}" class="card card-body max-w-3xl space-y-4">@csrf
        @if($kpi->exists) @method('PUT') @endif
        <div><label for="name" class="form-label">What is measured</label>
            <input id="name" name="name" value="{{ old('name', $kpi->name) }}" required maxlength="200" class="form-input" placeholder="e.g. Share of monthly returns accepted by the 10th">
            @error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="description" class="form-label">How it is worked out (optional)</label>
            <textarea id="description" name="description" rows="2" maxlength="2000" class="form-input">{{ old('description', $kpi->description) }}</textarea></div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div><label for="category" class="form-label">Area</label>
                <select id="category" name="category" class="form-input">@foreach(\App\Models\PlanningKpi::CATEGORIES as $v => $l)<option value="{{ $v }}" @selected(old('category', $kpi->category) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="measure" class="form-label">Measured in</label>
                <select id="measure" name="measure" class="form-input">@foreach(\App\Models\PlanningKpi::MEASURES as $v => $l)<option value="{{ $v }}" @selected(old('measure', $kpi->measure) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="frequency" class="form-label">Read</label>
                <select id="frequency" name="frequency" class="form-input">@foreach(\App\Models\PlanningKpi::FREQUENCIES as $v => $l)<option value="{{ $v }}" @selected(old('frequency', $kpi->frequency) === $v)>{{ $l }}</option>@endforeach</select></div>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div><label for="baseline" class="form-label">Baseline (optional)</label><input id="baseline" name="baseline" type="number" step="0.01" min="0" value="{{ old('baseline', $kpi->baseline) }}" class="form-input"></div>
            <div><label for="target" class="form-label">Target</label><input id="target" name="target" type="number" step="0.01" min="0" required value="{{ old('target', $kpi->target) }}" class="form-input">
                @error('target')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="higher_is_better" class="form-label">Better when the figure is</label>
                <select id="higher_is_better" name="higher_is_better" class="form-input"><option value="1" @selected((string) old('higher_is_better', (int) $kpi->higher_is_better) === '1')>Higher</option><option value="0" @selected((string) old('higher_is_better', (int) $kpi->higher_is_better) === '0')>Lower (e.g. days taken)</option></select></div>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="directorate_id" class="form-label">Unit answerable</label>
                <select id="directorate_id" name="directorate_id" class="form-input"><option value="">Service-wide (Planning reads it)</option>
                    @foreach($units as $u)<option value="{{ $u->id }}" @selected((int) old('directorate_id', $kpi->directorate_id) === $u->id)>{{ $u->name }}</option>@endforeach</select>
                @error('directorate_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label class="form-label">Officer who records it (optional)</label>
                <x-picker name="reporter_id" :options="$userOptions" :selected="old('reporter_id', $kpi->reporter_id)" />
                <p class="mt-1 text-xs text-gray-500">If none, the head of the unit records it.</p></div>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="starts_on" class="form-label">Read from</label><input id="starts_on" name="starts_on" type="date" required value="{{ old('starts_on', $kpi->starts_on?->format('Y-m-d')) }}" class="form-input">
                @error('starts_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            @if($kpi->exists)
                <div><label for="is_active" class="form-label">In use</label>
                    <select id="is_active" name="is_active" class="form-input"><option value="1" @selected($kpi->is_active)>Yes</option><option value="0" @selected(! $kpi->is_active)>No, retired</option></select></div>
            @endif
        </div>
        <div class="flex gap-2"><button class="btn-primary">{{ $kpi->exists ? 'Save' : 'Set up' }}</button><a href="{{ $kpi->exists ? route('planning.kpis.show', $kpi) : route('planning.kpis.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
