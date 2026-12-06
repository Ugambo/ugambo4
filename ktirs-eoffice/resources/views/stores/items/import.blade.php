<x-app-layout title="Import the stores catalogue">
    <x-slot name="header">Import the stores catalogue</x-slot>
    @include('stores.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route('stores.items.import.store') }}" enctype="multipart/form-data" class="card space-y-4 p-5 lg:col-span-2">
            @csrf
            <p class="text-sm text-gray-700">Upload an Excel sheet saved as CSV. Items are matched by code: new codes are added, existing ones updated.
                If a row has an <strong>opening_quantity</strong>, it is entered as that store's opening balance at the <strong>unit_cost</strong> given,
                once per store and item (an item already stocked in that store is skipped).</p>
            <div>
                <label for="csv" class="form-label">CSV file <span class="text-red-600">*</span></label>
                <input id="csv" name="csv" type="file" accept=".csv,text/csv" required class="form-input">
                @error('csv')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div class="flex flex-wrap gap-2"><button class="btn-primary">Import</button><a href="{{ route('stores.items.template') }}" class="btn-secondary">Download the template</a></div>
        </form>
        <aside class="card p-5 text-sm">
            <h2 class="mb-2 font-semibold">Columns</h2>
            <dl class="space-y-1 text-gray-700">
                <div><dt class="inline font-mono">code, name, unit</dt> <dd class="inline">— required</dd></div>
                <div><dt class="inline font-mono">category</dt> <dd class="inline">— one of: {{ implode(', ', array_keys($categories)) }}</dd></div>
                <div><dt class="inline font-mono">reorder_level, description</dt> <dd class="inline">— optional</dd></div>
                <div><dt class="inline font-mono">store_code, opening_quantity, unit_cost</dt> <dd class="inline">— for opening balances. Stores:
                    {{ $stores->map(fn ($s) => $s->code.' ('.$s->name.')')->join(', ') ?: 'add a store first' }}</dd></div>
            </dl>
            <p class="mt-3 text-xs text-gray-500">At most {{ number_format($limit) }} rows per file. The import is recorded in the audit log.</p>
        </aside>
    </div>
</x-app-layout>
