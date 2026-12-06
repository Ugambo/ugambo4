<x-app-layout :title="$store->exists ? 'Edit '.$store->name : 'Add a store'">
    <x-slot name="header">{{ $store->exists ? 'Edit '.$store->name : 'Add a store' }}</x-slot>
    @include('stores.partials.nav')

    <form method="POST" action="{{ $store->exists ? route('stores.update', $store) : route('stores.store') }}" class="card max-w-3xl space-y-4 p-5">
        @csrf
        @if($store->exists) @method('PUT') @endif
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <x-form.input name="name" label="Name" :value="$store->name" required class="sm:col-span-2" placeholder="e.g. Main Store" />
            <x-form.input name="code" label="Code" :value="$store->code" required help="Short, e.g. MAIN" />
            <x-form.input name="location" label="Location" :value="$store->location" class="sm:col-span-3" placeholder="e.g. Headquarters, ground floor, room G12" />
            <x-form.select name="keeper_id" label="Storekeeper" :options="$keepers" :value="$store->keeper_id" placeholder="Any storekeeper" class="sm:col-span-2"
                           help="Only people with the Storekeeper role are listed. ICT gives the role in Admin → Users." />
            <x-form.select name="directorate_id" label="Directorate" :options="$directorates" :value="$store->directorate_id" placeholder="None (the EC approves)"
                           help="Its Director approves adjustments and count differences." />
        </div>
        <div>
            <label for="notes" class="form-label">Notes</label>
            <textarea id="notes" name="notes" rows="2" class="form-input">{{ old('notes', $store->notes) }}</textarea>
        </div>
        <x-form.checkbox name="is_active" label="Open (can receive and issue)" :checked="$store->is_active ?? true" />
        <div class="flex gap-2"><button class="btn-primary">Save</button><a href="{{ route('stores.setup') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
