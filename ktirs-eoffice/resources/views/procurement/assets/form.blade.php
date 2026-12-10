@php $editing = $asset->exists; @endphp
<x-app-layout :title="$editing ? 'Edit '.$asset->tag : 'Enter a fixed asset'">
    <x-slot name="header">{{ $editing ? 'Edit '.$asset->tag : 'Enter a fixed asset' }}</x-slot>
    @include('procurement.partials.nav')

    <form method="POST" action="{{ $editing ? route('procurement.assets.update', $asset) : route('procurement.assets.store') }}" enctype="multipart/form-data" class="card card-body max-w-3xl space-y-4 text-sm">@csrf
        @if($editing)@method('PUT')@endif
        @if($line)
            <input type="hidden" name="purchase_order_id" value="{{ $line->purchase_order_id }}">
            <p class="rounded bg-gray-50 p-3">From <a href="{{ route('procurement.orders.show', $line->order) }}" class="font-mono text-brand-700 hover:underline">{{ $line->order->number }}</a>: {{ $line->description }} ({{ rtrim(rtrim(number_format((float) $line->received_quantity, 2), '0'), '.') }} {{ $line->unit }} received)</p>
        @endif
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="sm:col-span-2"><label for="name" class="form-label">Asset</label><input id="name" name="name" required maxlength="255" value="{{ old('name', $asset->name) }}" placeholder="For example: 100 kVA diesel generator" class="form-input">@error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
            @unless($editing)
                <div><label for="category" class="form-label">Category</label><select id="category" name="category" required class="form-input">@foreach($categories as $v => $l)<option value="{{ $v }}" @selected(old('category', $asset->category?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            @endunless
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div><label for="make_model" class="form-label">Make and model</label><input id="make_model" name="make_model" maxlength="255" value="{{ old('make_model', $asset->make_model) }}" class="form-input"></div>
            <div><label for="serial_number" class="form-label">Serial number</label><input id="serial_number" name="serial_number" maxlength="255" value="{{ old('serial_number', $asset->serial_number) }}" class="form-input"></div>
            @unless($editing)
                <div><label for="quantity" class="form-label">How many alike</label><input id="quantity" name="quantity" type="number" min="1" max="100" value="{{ old('quantity', $line ? max(1, (int) $line->received_quantity) : 1) }}" class="form-input">
                    <p class="mt-1 text-xs text-gray-500">Each gets its own tag (no serial number when more than one).</p>@error('quantity')<p class="form-error">{{ $message }}</p>@enderror</div>
            @endunless
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div><label for="acquired_on" class="form-label">Acquired on</label><input id="acquired_on" name="acquired_on" type="date" value="{{ old('acquired_on', $asset->acquired_on?->toDateString()) }}" class="form-input">@error('acquired_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="cost" class="form-label">Cost each (₦)</label><input id="cost" name="cost" type="number" min="0" step="0.01" value="{{ old('cost', $asset->cost) }}" class="form-input">@error('cost')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="supplier_id" class="form-label">Supplier</label><select id="supplier_id" name="supplier_id" class="form-input"><option value="">—</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id', $asset->supplier_id) == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        </div>
        @unless($editing)
            @include('procurement.partials.place', ['asset' => null])
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div><label for="condition" class="form-label">Condition</label><select id="condition" name="condition" required class="form-input">@foreach($conditions as $v => $l)<option value="{{ $v }}" @selected(old('condition', 'good') === $v)>{{ $l }}</option>@endforeach</select></div>
                <div><label for="attachments" class="form-label">Papers (invoice, title deed, warranty)</label><input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
            </div>
        @endunless
        <div><label for="notes" class="form-label">Notes</label><textarea id="notes" name="notes" rows="2" maxlength="2000" class="form-input">{{ old('notes', $asset->notes) }}</textarea></div>
        <div class="flex flex-wrap gap-2"><button class="btn-primary">Save</button><a href="{{ $editing ? route('procurement.assets.show', $asset) : route('procurement.assets.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
