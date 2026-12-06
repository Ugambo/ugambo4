@php $editing = $file->exists; @endphp
<x-app-layout :title="$editing ? 'Edit '.$file->file_number : 'Open a file'">
    <x-slot name="header">{{ $editing ? 'Edit file '.$file->file_number : 'Open a file' }}</x-slot>

    <form method="POST" action="{{ $editing ? route('files.update', $file) : route('files.store') }}" class="mx-auto max-w-3xl space-y-6"
          x-data="{ dir: @js((string) old('directorate_id', $file->directorate_id)), category: @js(old('category', $file->category?->value)) }">
        @csrf
        @if($editing) @method('PUT') @endif

        <section class="card">
            <div class="card-header"><h2 class="font-semibold">The file</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                @if($canManage)
                    <x-form.input name="file_number" label="File number" :value="$file->file_number" class="sm:col-span-2"
                                  :help="$editing ? 'Change only to correct a mistake: the number is printed on the jacket.' : 'Leave blank for a new number ('.$numberFormat.'). For an existing paper file, type the number on its jacket.'" />
                @endif
                <x-form.input name="title" label="Title" :value="$file->title" required class="sm:col-span-2" help="As written on the jacket, e.g. “Revenue policy guidelines” or “Sunrise Bottling Co. Ltd — tax matters”." />
                <x-form.select name="category" label="Kind of file" :options="$categories" :value="$file->category" required x-model="category" />
                <div>
                    @if($canManage)
                        <label for="classification" class="form-label">Classification<span class="text-red-600"> *</span></label>
                        <select id="classification" name="classification" class="form-input" required>
                            @foreach($classifications as $c)
                                <option value="{{ $c->value }}" @selected(old('classification', $file->classification?->value) === $c->value)>{{ $c->label() }} — {{ $c->help() }}</option>
                            @endforeach
                        </select>
                        <p class="form-help" x-show="category === 'personal'">Staff personal files are usually Confidential.</p>
                        @error('classification')<p class="form-error">{{ $message }}</p>@enderror
                    @else
                        <p class="form-label">Classification</p>
                        <p class="mt-1 text-sm"><span class="badge {{ $file->classification->badgeClasses() }}">{{ $file->classification->label() }}</span> <span class="text-gray-500">(Registry changes this)</span></p>
                    @endif
                </div>
                <div class="sm:col-span-2">
                    <label for="description" class="form-label">Description</label>
                    <textarea id="description" name="description" rows="2" maxlength="2000" class="form-input">{{ old('description', $file->description) }}</textarea>
                </div>
                <x-form.input name="tags" label="Tags" :value="old('tags', $file->tagLine())" class="sm:col-span-2"
                              help="Words people will search with, separated by commas, e.g. PAYE, 2025 audit, Funtua." />
                <div x-show="category === 'personal'" class="sm:col-span-2">
                    <x-form.input name="staff_file_number" label="Staff file number (links the HR record)" :value="old('staff_file_number', $file->staffRecord?->file_number)" />
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Owner and keeping</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="directorate_id" class="form-label">Directorate</label>
                    <select id="directorate_id" name="directorate_id" class="form-input" x-model="dir">
                        @if($noDirectorateAllowed || ($file->exists && ! $file->directorate_id))<option value="">Office of the Executive Chairman</option>@endif
                        @foreach($directorates as $d)<option value="{{ $d->id }}">{{ $d->name }} ({{ $d->abbreviation }})</option>@endforeach
                    </select>
                    @error('directorate_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="department_id" class="form-label">Department (optional)</label>
                    <select id="department_id" name="department_id" class="form-input">
                        <option value="">Whole directorate</option>
                        @foreach($departments as $dep)
                            <option value="{{ $dep->id }}" x-show="dir === '{{ $dep->directorate_id }}'" @selected((string) old('department_id', $file->department_id) === (string) $dep->id)>{{ $dep->name }}</option>
                        @endforeach
                    </select>
                    @error('department_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                @if($canManage)
                    <div class="sm:col-span-2">
                        <label class="form-label">Custodian<span class="text-red-600"> *</span></label>
                        <x-picker name="custodian_id" :options="$people" :selected="old('custodian_id', $defaultCustodian)" />
                        <p class="form-help">Keeps the file and approves requests for it: usually a Registry officer, or the unit's records officer.</p>
                        @error('custodian_id')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                @endif
                <x-form.input name="location" label="Where the paper jacket is kept" :value="$file->location" help="e.g. Registry, cabinet 3, shelf B. Leave blank for e-files only." />
                <x-form.input name="opened_on" label="Date opened" type="date" :value="$file->opened_on?->toDateString()" :max="now()->toDateString()" />
            </div>
        </section>

        <div class="flex gap-2">
            <button class="btn-primary">{{ $editing ? 'Save' : 'Open the file' }}</button>
            <a href="{{ $editing ? route('files.show', $file) : route('files.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
