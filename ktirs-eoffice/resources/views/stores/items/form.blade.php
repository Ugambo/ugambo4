<x-app-layout :title="$item->exists ? 'Edit '.$item->code : 'Add an item'">
    <x-slot name="header">{{ $item->exists ? 'Edit '.$item->code : 'Add an item to the catalogue' }}</x-slot>
    @include('stores.partials.nav')

    <form method="POST" action="{{ $item->exists ? route('stores.items.update', $item) : route('stores.items.store') }}" class="card max-w-3xl space-y-4 p-5">
        @csrf
        @if($item->exists) @method('PUT') @endif
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <x-form.input name="code" label="Item code" :value="$item->code" required help="e.g. STN-001. Staff can type it on a requisition." />
            <x-form.input name="name" label="Name" :value="$item->name" required class="sm:col-span-2" placeholder="e.g. A4 paper, 80gsm" />
            <x-form.select name="category" label="Category" :options="$categories" :value="$item->category" required />
            <x-form.input name="unit" label="Unit of issue" :value="$item->unit" required placeholder="e.g. ream, packet, piece" />
            <x-form.input name="reorder_level" label="Reorder level" type="number" step="0.01" min="0" :value="$item->reorder_level" required help="The keeper is told when stock falls to this. 0 for no alert." />
        </div>
        <div>
            <label for="description" class="form-label">Description</label>
            <textarea id="description" name="description" rows="2" class="form-input">{{ old('description', $item->description) }}</textarea>
        </div>
        @if($item->exists)
            <x-form.checkbox name="is_active" label="Still stocked" :checked="$item->is_active" help="Untick to take it out of the catalogue. Its stock must be zero first." />
            @error('is_active')<p class="form-error">{{ $message }}</p>@enderror
        @endif
        <div class="flex gap-2"><button class="btn-primary">Save</button><a href="{{ $item->exists ? route('stores.items.show', $item) : route('stores.items.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
