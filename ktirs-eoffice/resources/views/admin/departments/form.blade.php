@php $editing = $department->exists; @endphp
<x-app-layout :title="$editing ? 'Edit department' : 'New department'">
    <x-slot name="header">{{ $editing ? 'Edit: '.$department->name : 'New department or unit' }}</x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <form method="POST" action="{{ $editing ? route('admin.departments.update', $department) : route('admin.departments.store') }}" class="card">
            @csrf
            @if($editing) @method('PUT') @endif
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-form.select name="directorate_id" label="Directorate" :options="$directorates->pluck('name', 'id')" :value="$department->directorate_id" placeholder="Choose…" required class="sm:col-span-2" />
                <x-form.input name="name" label="Name" :value="$department->name" required />
                <x-form.input name="abbreviation" label="Abbreviation" :value="$department->abbreviation" maxlength="20" />
                <x-form.select name="type" label="Type" :options="$types" :value="$department->type" required />
                <x-form.select name="head_user_id" label="Head of Department/Unit (optional)"
                               :options="$users->mapWithKeys(fn ($u) => [$u->id => $u->name.' — '.($u->directorate?->abbreviation ?? 'no directorate')])"
                               :value="$department->head_user_id" placeholder="Not set" help="Must be posted to the same directorate." />
                <x-form.checkbox name="is_active" label="Active" :checked="$department->is_active" />
            </div>
            <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
                <button class="btn-primary">{{ $editing ? 'Save changes' : 'Create' }}</button>
                <a href="{{ route('admin.departments.index') }}" class="btn-secondary">Cancel</a>
            </div>
        </form>

        @if($editing)
            <form method="POST" action="{{ route('admin.departments.destroy', $department) }}" class="card card-body flex flex-wrap items-center justify-between gap-3"
                  onsubmit="return confirm('Archive this department? Only allowed when no staff are posted to it.')">
                @csrf @method('DELETE')
                <p class="text-sm text-gray-600">Archive a department created by mistake. Otherwise mark it inactive.</p>
                <button class="btn-danger btn-sm">Archive</button>
            </form>
        @endif
    </div>
</x-app-layout>
