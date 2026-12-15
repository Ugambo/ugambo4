<x-app-layout :title="$mda->exists ? 'Edit '.$mda->name : 'Add an MDA'">
    <x-slot name="header">{{ $mda->exists ? 'Edit '.$mda->name : 'Add an MDA to the register' }}</x-slot>
    @include('ntr.nav')

    <form method="POST" action="{{ $mda->exists ? route('ntr.mdas.update', $mda) : route('ntr.mdas.store') }}" class="mx-auto max-w-3xl space-y-5">
        @csrf
        @if($mda->exists) @method('PUT') @endif
        <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-form.input name="name" label="Name" :value="$mda->name" maxlength="200" required class="sm:col-span-2" placeholder="e.g. Ministry of Lands and Physical Planning" />
            <x-form.input name="abbreviation" label="Short name" :value="$mda->abbreviation" maxlength="20" />
            <x-form.select name="kind" label="Kind" :options="$kinds" :value="$mda->kind?->value" required />
            <x-form.input name="parent" label="Under (ministry)" :value="$mda->parent" maxlength="200" help="For an agency or board: the ministry it is under." class="sm:col-span-2" />
            <div class="sm:col-span-2">
                <label for="revenue_items" class="form-label">Revenue it collects</label>
                <textarea id="revenue_items" name="revenue_items" rows="3" maxlength="5000" class="form-input" placeholder="e.g. Certificate of occupancy fees, ground rent, survey fees">{{ old('revenue_items', $mda->revenue_items) }}</textarea>
            </div>
            <x-form.select name="frequency" label="Sends returns" :options="['monthly' => 'Every month', 'quarterly' => 'Every quarter']" :value="$mda->frequency" required />
            <x-form.input name="returns_from" type="month" label="Returns expected from" :value="$mda->returns_from?->format('Y-m')" required help="The first period a return is expected for." />
            <x-form.select name="desk_officer_id" label="Desk officer" :options="$officers->pluck('name', 'id')->all()" :value="$mda->desk_officer_id" placeholder="Not assigned" />
            @if ($mda->exists)
                <div class="flex items-end pb-2"><x-form.checkbox name="is_active" label="Still collecting for the State" :checked="$mda->is_active" /></div>
            @endif
        </div>
        <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <p class="font-semibold sm:col-span-2">Who to write to</p>
            <x-form.input name="contact_title" label="Title" :value="$mda->contact_title" maxlength="150" placeholder="e.g. The Permanent Secretary" />
            <x-form.input name="contact_name" label="Name" :value="$mda->contact_name" maxlength="150" />
            <x-form.input name="address" label="Address" :value="$mda->address" maxlength="300" class="sm:col-span-2" />
            <x-form.input name="phone" label="Phone" :value="$mda->phone" maxlength="30" />
            <x-form.input name="email" type="email" label="Email" :value="$mda->email" maxlength="150" />
            <div class="sm:col-span-2">
                <label for="notes" class="form-label">Notes</label>
                <textarea id="notes" name="notes" rows="3" maxlength="5000" class="form-input">{{ old('notes', $mda->notes) }}</textarea>
            </div>
        </div>
        <div class="flex gap-2"><button class="btn-primary">Save</button><a href="{{ $mda->exists ? route('ntr.mdas.show', $mda) : route('ntr.mdas.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
