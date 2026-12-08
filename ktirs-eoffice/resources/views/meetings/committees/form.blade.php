<x-app-layout :title="$committee->exists ? $committee->name : 'Set up a committee'">
    <x-slot name="header">{{ $committee->exists ? $committee->name : 'Set up a committee' }}</x-slot>
    @include('meetings.partials.nav')

    <form method="POST" action="{{ $committee->exists ? route('meetings.committees.update', $committee) : route('meetings.committees.store') }}" class="card max-w-3xl space-y-4 p-6">
        @csrf @if($committee->exists) @method('PUT') @endif
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="sm:col-span-2"><label for="name" class="form-label">Name</label>
                <input id="name" name="name" required maxlength="150" value="{{ old('name', $committee->name) }}" placeholder="e.g. Executive Management Committee" class="form-input">
                @error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="code" class="form-label">Short code</label>
                <input id="code" name="code" required maxlength="20" value="{{ old('code', $committee->code) }}" placeholder="EXCOM" class="form-input font-mono uppercase">
                <p class="form-help">Used in meeting numbers, e.g. KTIRS/EXCOM/MTG/{{ now()->year }}/0001.</p>
                @error('code')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div><label for="description" class="form-label">What it is for (optional)</label>
            <textarea id="description" name="description" rows="2" maxlength="2000" class="form-input">{{ old('description', $committee->description) }}</textarea></div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label class="form-label">Chair</label><x-picker name="chair_id" :options="$userOptions" :selected="old('chair_id', $committee->chair_id)" />@error('chair_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label class="form-label">Secretary</label><x-picker name="secretary_id" :options="$userOptions" :selected="old('secretary_id', $committee->secretary_id)" />
                <p class="form-help">Prepares the agenda, sends the notice and writes the minutes.</p>@error('secretary_id')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div><label class="form-label">Members</label>
            <x-picker name="member_ids" :options="$userOptions" :multiple="true" :selected="old('member_ids', $committee->exists ? $committee->members->pluck('id')->all() : [])" />
            <p class="form-help">The chair and the secretary are on every meeting's list already.</p>@error('member_ids')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label class="form-label">File the minutes go into{{ $requireFile ? '' : ' (optional)' }}</label>
            <x-file-picker name="file_id" :selected="old('file_id') ? \App\Models\OfficeFile::find(old('file_id')) : $committee->file" />
            <p class="form-help">Approved minutes are filed here as a new folio.</p>@error('file_id')<p class="form-error">{{ $message }}</p>@enderror</div>
        @if($committee->exists)<x-form.checkbox name="is_active" label="Still meets" :checked="old('is_active', $committee->is_active)" />@endif
        <div class="flex gap-2"><button class="btn-primary">Save</button><a href="{{ route('meetings.committees.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
