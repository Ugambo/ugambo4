@php $editing = $directorate->exists; @endphp
<x-app-layout :title="$editing ? 'Edit directorate' : 'New directorate'">
    <x-slot name="header">{{ $editing ? 'Edit directorate: '.$directorate->name : 'New directorate' }}</x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <form method="POST" action="{{ $editing ? route('admin.executive-directorates.update', $directorate) : route('admin.executive-directorates.store') }}" class="card">
            @csrf
            @if($editing) @method('PUT') @endif
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-form.input name="name" label="Name" :value="$directorate->name" required class="sm:col-span-2" help="e.g. Revenue Operations Directorate" />
                <x-form.input name="abbreviation" label="Code" :value="$directorate->abbreviation" required maxlength="20" help="Letters, numbers and hyphens, e.g. ROD." />
                <x-form.input name="sort_order" label="Display order" type="number" min="0" :value="$directorate->sort_order ?? 0" />
                <x-form.select name="ed_user_id" label="Executive Director" :options="$eds->pluck('name', 'id')" :value="$directorate->ed_user_id" placeholder="Not set"
                               help="Users with the rank Executive Director. Its departments report to them." class="sm:col-span-2" />
                <div class="sm:col-span-2">
                    <label for="description" class="form-label">Description</label>
                    <textarea id="description" name="description" rows="3" class="form-input">{{ old('description', $directorate->description) }}</textarea>
                </div>
                <x-form.checkbox name="is_active" label="Active" :checked="$directorate->is_active" />
            </div>
            <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
                <button class="btn-primary">{{ $editing ? 'Save changes' : 'Create directorate' }}</button>
                <a href="{{ route('admin.executive-directorates.index') }}" class="btn-secondary">Cancel</a>
            </div>
        </form>

        @if($editing)
            <form method="POST" action="{{ route('admin.executive-directorates.destroy', $directorate) }}" class="card card-body flex flex-wrap items-center justify-between gap-3"
                  onsubmit="return confirm('Archive this directorate? Only allowed when it has no departments.')">
                @csrf @method('DELETE')
                <p class="text-sm text-gray-600">Archive a directorate created by mistake. Otherwise mark it inactive.</p>
                <button class="btn-danger btn-sm">Archive</button>
            </form>
        @endif
    </div>
</x-app-layout>
