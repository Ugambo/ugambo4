@php $editing = $service->exists; @endphp
<x-app-layout :title="$editing ? 'Edit online service' : 'New online service'">
    <x-slot name="header">{{ $editing ? 'Edit online service: '.$service->name : 'New online service' }}</x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <form method="POST" action="{{ $editing ? route('admin.online-services.update', $service) : route('admin.online-services.store') }}" class="card">
            @csrf
            @if($editing) @method('PUT') @endif
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-form.input name="name" label="Name" :value="$service->name" required maxlength="120" class="sm:col-span-2" help="e.g. Revenue Portal" />
                <x-form.input name="url" label="Address" type="url" :value="$service->url" required maxlength="255" class="sm:col-span-2" help="The full address, starting https://" />
                <div class="sm:col-span-2">
                    <label for="description" class="form-label">Description</label>
                    <textarea id="description" name="description" rows="2" maxlength="400" class="form-input">{{ old('description', $service->description) }}</textarea>
                    @error('description')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <x-form.select name="icon" label="Icon" :options="\App\Models\OnlineService::ICONS" :value="$service->icon" required />
                <x-form.input name="sort_order" label="Display order" type="number" min="0" max="9999" :value="$service->sort_order ?? 0" required />
                <x-form.select name="key" label="Tax assistance uses it for" :options="\App\Models\OnlineService::KEYS" :value="$service->key" placeholder="Nothing" class="sm:col-span-2"
                               help="When a visitor asks the tax assistance about this, it links to this service. Each can be set on one service only." />
                <div class="space-y-2 sm:col-span-2">
                    <x-form.checkbox name="show_in_shortcuts" label="In the “Go directly to” bar under the banner" :checked="$service->show_in_shortcuts" />
                    <x-form.checkbox name="show_in_footer" label="In the footer under Official portals" :checked="$service->show_in_footer" />
                    <x-form.checkbox name="is_active" label="Shown on the landing page" :checked="$service->is_active" />
                </div>
            </div>
            <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
                <button class="btn-primary">{{ $editing ? 'Save changes' : 'Add online service' }}</button>
                <a href="{{ route('admin.online-services.index') }}" class="btn-secondary">Cancel</a>
            </div>
        </form>

        @if($editing)
            <form method="POST" action="{{ route('admin.online-services.destroy', $service) }}" class="card card-body flex flex-wrap items-center justify-between gap-3"
                  data-confirm="Remove this online service from the landing page?">
                @csrf @method('DELETE')
                <p class="text-sm text-gray-600">Remove a service that is no longer offered. To hide it for a while, untick “Shown on the landing page”.</p>
                <button class="btn-danger btn-sm">Remove</button>
            </form>
        @endif
    </div>
</x-app-layout>
