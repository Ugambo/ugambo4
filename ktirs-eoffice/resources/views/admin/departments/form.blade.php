@php $editing = $department->exists; @endphp
<x-app-layout :title="$editing ? 'Edit unit' : 'New unit'">
    <x-slot name="header">{{ $editing ? 'Edit: '.$department->name : 'New unit, Area Revenue Office or desk' }}</x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <form method="POST" action="{{ $editing ? route('admin.departments.update', $department) : route('admin.departments.store') }}" class="card"
              x-data="{ type: @js(old('type', $department->type)) }">
            @csrf
            @if($editing) @method('PUT') @endif
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="type" class="form-label">Type<span class="text-red-600"> *</span></label>
                    <select id="type" name="type" class="form-input" x-model="type" required>
                        @foreach($types as $v => $l)<option value="{{ $v }}" @selected(old('type', $department->type) === $v)>{{ $l }}</option>@endforeach
                    </select>
                    @error('type')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div x-show="type === 'desk'" x-cloak>
                    <x-form.select name="parent_id" label="Area Revenue Office" :options="$offices->pluck('name', 'id')" :value="$department->parent_id" placeholder="Choose…" />
                </div>
                <x-form.select name="directorate_id" label="Department" :options="$directorates->pluck('name', 'id')" :value="$department->directorate_id" placeholder="Choose…" required class="sm:col-span-2"
                               help="Area Revenue Offices belong to Field Operations. A desk takes its office's department." />
                <x-form.input name="name" label="Name" :value="$department->name" required />
                <x-form.input name="abbreviation" label="Code" :value="$department->abbreviation" maxlength="20" />
                <div class="sm:col-span-2" x-show="type === 'area_office'" x-cloak>
                    <x-form.input name="location" label="Address" :value="$department->location" maxlength="255" />
                </div>
                <x-form.select name="head_user_id" label="Head (Head of Unit, Area Revenue Controller or desk head; optional)"
                               :options="$users->mapWithKeys(fn ($u) => [$u->id => $u->name.' — '.($u->directorate?->abbreviation ?? 'no department')])"
                               :value="$department->head_user_id" placeholder="Not set" help="Must be posted to the same department." class="sm:col-span-2" />
                <x-form.checkbox name="is_active" label="Active" :checked="$department->is_active" />
            </div>
            <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
                <button class="btn-primary">{{ $editing ? 'Save changes' : 'Create' }}</button>
                <a href="{{ route('admin.departments.index') }}" class="btn-secondary">Cancel</a>
            </div>
        </form>

        @if($editing)
            <form method="POST" action="{{ route('admin.departments.destroy', $department) }}" class="card card-body flex flex-wrap items-center justify-between gap-3"
                  onsubmit="return confirm('Archive this unit? Only allowed when no staff are posted to it and it has no desks.')">
                @csrf @method('DELETE')
                <p class="text-sm text-gray-600">Archive a unit created by mistake. Otherwise mark it inactive.</p>
                <button class="btn-danger btn-sm">Archive</button>
            </form>
        @endif
    </div>
</x-app-layout>
