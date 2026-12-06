@php
    use App\Enums\StockVoucherKind as K;
    $title = ['receipt' => 'Receive goods', 'return' => 'Return to store', 'adjustment' => 'Stock adjustment or write-off', 'transfer' => 'Transfer between stores', 'opening' => 'Opening balances'][$kind->value];
    $withCost = in_array($kind, [K::Receipt, K::Opening, K::Adjustment], true);
    $lines = old('lines', [['stock_item_id' => (string) ($preselect['item'] ?? ''), 'quantity' => '', 'unit_cost' => '', 'note' => '']]);
    $itemList = $items->map(fn ($i) => ['id' => $i->id, 'label' => $i->code.' — '.$i->name, 'unit' => $i->unit])->values();
@endphp
<x-app-layout :title="$title">
    <x-slot name="header">{{ $title }}</x-slot>
    @include('stores.partials.nav')

    <p class="mb-4 max-w-3xl text-sm text-gray-600">
        @switch($kind->value)
            @case('receipt') Record goods delivered by a supplier, after they are counted and inspected. Attach the delivery note or invoice. Stock goes up at once at the cost entered. @break
            @case('return') Record items a unit brings back to the store (unused, or no longer needed). Stock goes up at once. @break
            @case('adjustment') Use + to add and − to remove (e.g. −3 for three damaged reams). Stock changes only when the Director over the store (or the EC) approves. @break
            @case('transfer') Move items from one store to another. Both stores' records change at once. @break
            @case('opening') Enter what a store already holds when it starts using the e-Office. For many items, use <a href="{{ route('stores.items.import') }}" class="text-brand-700 underline">the catalogue import</a>. @break
        @endswitch
    </p>

    <form method="POST" action="{{ route('stores.vouchers.store', $kind->value) }}" enctype="multipart/form-data" class="space-y-4"
          x-data="{
              storeId: @js((string) old('store_id', $preselect['store'] ?? ($stores->first()?->id ?? ''))),
              stock: @js((object) $stock),
              items: @js($itemList),
              lines: @js(array_values($lines)),
              info(id) { const s = this.stock[this.storeId] || {}; return s[id] || { q: 0, c: 0 } },
              unit(id) { const i = this.items.find(x => String(x.id) === String(id)); return i ? i.unit : '' },
              add() { this.lines.push({ stock_item_id: '', quantity: '', unit_cost: '', note: '' }) },
          }">
        @csrf
        <section class="card grid grid-cols-1 gap-4 p-4 sm:grid-cols-3">
            <div>
                <label for="store_id" class="form-label">{{ $kind === K::Transfer ? 'From store' : 'Store' }} <span class="text-red-600">*</span></label>
                <select id="store_id" name="store_id" x-model="storeId" class="form-input">@foreach($stores as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
                @error('store_id')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            @if($kind === K::Transfer)
                <x-form.select name="to_store_id" label="To store" :options="$stores->pluck('name', 'id')->all()" placeholder="Choose…" required />
            @endif
            <x-form.input name="occurred_at" label="Date and time" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" required max="{{ now()->format('Y-m-d\TH:i') }}" />
            @if($kind === K::Receipt)
                <x-form.input name="supplier" label="Supplier" required class="sm:col-span-2" />
                <x-form.input name="supplier_reference" label="Delivery note / invoice no." />
                <x-form.input name="order_reference" label="LPO / contract no." />
                <x-form.input name="inspected_by" label="Inspected and received by" class="sm:col-span-2" placeholder="Names of the receiving / inspection officers" />
            @endif
            @if($kind === K::Return)
                <div class="sm:col-span-2">
                    <label for="party_user_id" class="form-label">Returned by <span class="text-red-600">*</span></label>
                    <select id="party_user_id" name="party_user_id" class="form-input"><option value="">Choose…</option>
                        @foreach($people as $p)<option value="{{ $p->id }}" @selected((int) old('party_user_id') === $p->id)>{{ $p->name }}{{ $p->designation ? ' — '.$p->designation : '' }}</option>@endforeach</select>
                    @error('party_user_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            @endif
            @if($kind === K::Adjustment)
                <x-form.select name="reason" label="Reason" :options="$reasons" placeholder="Choose…" required class="sm:col-span-2" />
            @endif
        </section>

        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Items</h2><button type="button" class="btn-secondary btn-sm" @click="add()"><x-icon name="plus" class="h-3 w-3" /> Add line</button></div>
            @error('lines')<p class="form-error px-4 pt-3">{{ $message }}</p>@enderror
            <div class="divide-y divide-gray-100">
                <template x-for="(line, i) in lines" :key="i">
                    <div class="grid grid-cols-12 gap-2 p-3">
                        <div class="col-span-12 sm:col-span-5">
                            <label class="sr-only" :for="'item-' + i">Item</label>
                            <select :id="'item-' + i" :name="`lines[${i}][stock_item_id]`" x-model="line.stock_item_id" class="form-input mt-0">
                                <option value="">Choose an item…</option>
                                <template x-for="it in items" :key="it.id"><option :value="it.id" x-text="it.label" :selected="String(it.id) === String(line.stock_item_id)"></option></template>
                            </select>
                            <p class="mt-1 text-xs text-gray-500" x-show="line.stock_item_id" x-text="'In this store: ' + info(line.stock_item_id).q.toLocaleString() + ' ' + unit(line.stock_item_id) + (info(line.stock_item_id).c ? ' · average cost ₦' + info(line.stock_item_id).c.toLocaleString() : '')"></p>
                        </div>
                        <div class="col-span-4 sm:col-span-2">
                            <label class="sr-only" :for="'qty-' + i">Quantity</label>
                            <input :id="'qty-' + i" :name="`lines[${i}][quantity]`" x-model="line.quantity" type="number" step="0.01" @if($kind !== K::Adjustment) min="0" @endif
                                   placeholder="{{ $kind === K::Adjustment ? '+/− qty' : 'Quantity' }}" class="form-input mt-0">
                        </div>
                        @if($withCost)
                            <div class="col-span-4 sm:col-span-2">
                                <label class="sr-only" :for="'cost-' + i">Unit cost</label>
                                <input :id="'cost-' + i" :name="`lines[${i}][unit_cost]`" x-model="line.unit_cost" type="number" step="0.01" min="0"
                                       placeholder="{{ $kind === K::Adjustment ? 'Cost (if adding)' : 'Unit cost ₦' }}" class="form-input mt-0">
                            </div>
                        @endif
                        <div class="{{ $withCost ? 'col-span-3 sm:col-span-2' : 'col-span-7 sm:col-span-4' }}">
                            <label class="sr-only" :for="'note-' + i">Note</label>
                            <input :id="'note-' + i" :name="`lines[${i}][note]`" x-model="line.note" placeholder="Note" class="form-input mt-0">
                        </div>
                        <div class="col-span-1 flex items-center justify-end">
                            <button type="button" class="text-gray-400 hover:text-red-600" @click="lines.splice(i, 1); if (!lines.length) add()" aria-label="Remove line">&times;</button>
                        </div>
                    </div>
                </template>
            </div>
        </section>

        <section class="card grid grid-cols-1 gap-4 p-4 sm:grid-cols-2">
            <div>
                <label for="notes" class="form-label">Notes @if(in_array($kind, [K::Adjustment, K::Return], true))<span class="text-red-600">*</span>@endif</label>
                <textarea id="notes" name="notes" rows="3" class="form-input" placeholder="{{ $kind === K::Adjustment ? 'What happened, and who saw it' : '' }}">{{ old('notes') }}</textarea>
                @error('notes')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="attachments" class="form-label">Attachments</label>
                <input id="attachments" name="attachments[]" type="file" multiple class="form-input" accept="{{ collect($attachmentExtensions)->map(fn ($e) => '.'.$e)->join(',') }}">
                <p class="form-help">{{ $kind === K::Receipt ? 'Delivery note, invoice, inspection report.' : 'Any supporting paper (e.g. a report of the damage).' }}</p>
                @error('attachments')<p class="form-error">{{ $message }}</p>@enderror
                @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </section>

        <div class="flex flex-wrap gap-2">
            <button class="btn-primary">{{ $kind === K::Adjustment ? 'Send for approval' : 'Post' }}</button>
            <a href="{{ route('stores.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
