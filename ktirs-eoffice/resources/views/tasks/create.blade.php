<x-app-layout title="New task">
    <x-slot name="header">New task</x-slot>
    @include('directives.nav')

    <form method="POST" action="{{ route('tasks.store') }}" enctype="multipart/form-data" class="card max-w-3xl space-y-4 p-6">
        @csrf
        <div>
            <label class="form-label">For</label>
            <x-picker name="assigned_to" :options="$options" :selected="old('assigned_to', $selected)" />
            <p class="form-help">Pick yourself for a task on your own list. You can give tasks to officers under you; they report it done and you accept it.</p>
            @error('assigned_to')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="title" class="form-label">Task</label>
            <input id="title" name="title" value="{{ old('title') }}" maxlength="200" required class="form-input">
            @error('title')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="description" class="form-label">Details (optional)</label>
            <textarea id="description" name="description" rows="4" maxlength="5000" class="form-input">{{ old('description') }}</textarea>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label for="urgency" class="form-label">Urgency</label>
                <select id="urgency" name="urgency" class="form-input">@foreach($urgencies as $v => $l)<option value="{{ $v }}" @selected(old('urgency', 'normal') === $v)>{{ $l }}</option>@endforeach</select>
            </div>
            <div>
                <label for="starts_on" class="form-label">Start (optional)</label>
                <input id="starts_on" type="date" name="starts_on" value="{{ old('starts_on') }}" class="form-input">
            </div>
            <div>
                <label for="due_on" class="form-label">Due</label>
                <input id="due_on" type="date" name="due_on" value="{{ old('due_on', $due['normal']) }}" class="form-input">
                @error('due_on')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </div>
        <div>
            <label for="papers" class="form-label">Papers (optional)</label>
            <input id="papers" type="file" name="papers[]" multiple class="form-input">
            @error('papers.*')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div class="flex gap-2"><button class="btn-primary">Save task</button><a href="{{ route('tasks.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
