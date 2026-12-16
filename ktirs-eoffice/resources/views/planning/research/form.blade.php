<x-app-layout :title="$project->exists ? 'Change '.$project->number : 'Propose research'">
    <x-slot name="header">{{ $project->exists ? 'Change '.$project->number : 'Propose a research project' }}</x-slot>
    @include('planning.nav')

    <form method="POST" action="{{ $project->exists ? route('planning.research.update', $project) : route('planning.research.store') }}" enctype="multipart/form-data" class="mx-auto max-w-3xl space-y-5">@csrf
        @if($project->exists) @method('PUT') @endif
        <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><label for="title" class="form-label">Title <span class="text-red-600">*</span></label>
                <input id="title" name="title" value="{{ old('title', $project->title) }}" required maxlength="255" class="form-input" placeholder="e.g. Why small businesses in the markets do not file returns">
                @error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="kind" class="form-label">Kind</label>
                <select id="kind" name="kind" class="form-input">@foreach(\App\Models\ResearchProject::KINDS as $v => $l)<option value="{{ $v }}" @selected(old('kind', $project->kind) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="directorate_id" class="form-label">For (unit that asked, optional)</label>
                <select id="directorate_id" name="directorate_id" class="form-input"><option value="">The Service as a whole</option>
                    @foreach($units as $u)<option value="{{ $u->id }}" @selected((int) old('directorate_id', $project->directorate_id) === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label for="objectives" class="form-label">Objectives <span class="text-red-600">*</span></label>
                <textarea id="objectives" name="objectives" rows="4" required maxlength="5000" class="form-input">{{ old('objectives', $project->objectives) }}</textarea>
                @error('objectives')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="methodology" class="form-label">How it will be done</label>
                <textarea id="methodology" name="methodology" rows="3" maxlength="5000" class="form-input" placeholder="Survey, interviews, analysis of returns…">{{ old('methodology', $project->methodology) }}</textarea></div>
            <div class="sm:col-span-2"><label for="scope" class="form-label">Scope</label>
                <textarea id="scope" name="scope" rows="2" maxlength="2000" class="form-input" placeholder="Areas, taxpayers, years covered">{{ old('scope', $project->scope) }}</textarea></div>
        </div>
        <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label class="form-label">Lead <span class="text-red-600">*</span></label><x-picker name="lead_id" :options="$userOptions" :selected="old('lead_id', $project->lead_id)" />
                @error('lead_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label class="form-label">Team</label><x-picker name="team_ids" :options="$userOptions" :selected="old('team_ids', $project->team_ids ?? [])" multiple />
                @error('team_ids')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="starts_on" class="form-label">Starts</label><input id="starts_on" name="starts_on" type="date" value="{{ old('starts_on', $project->starts_on?->format('Y-m-d')) }}" class="form-input"></div>
            <div><label for="ends_on" class="form-label">Ends</label><input id="ends_on" name="ends_on" type="date" value="{{ old('ends_on', $project->ends_on?->format('Y-m-d')) }}" class="form-input">
                @error('ends_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="budget" class="form-label">Budget (₦, optional)</label><input id="budget" name="budget" type="number" step="0.01" min="0" value="{{ old('budget', $project->budget) }}" class="form-input"></div>
            @unless($project->exists)
                <div><label for="attachments" class="form-label">Proposal papers</label><input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">
                    @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
            @endunless
        </div>
        <div class="flex flex-wrap items-center gap-2"><button class="btn-primary">{{ $project->exists ? 'Save' : 'Send for approval' }}</button>
            <a href="{{ $project->exists ? route('planning.research.show', $project) : route('planning.research.index') }}" class="btn-secondary">Cancel</a>
            @unless($project->exists)<span class="text-xs text-gray-500">It goes to {{ \App\Support\PlanningAccess::researchApprover(auth()->user())?->name ?? 'the approver' }} for approval.</span>@endunless</div>
    </form>
</x-app-layout>
