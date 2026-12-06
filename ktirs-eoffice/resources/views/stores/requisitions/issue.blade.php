@php $q = fn ($n) => \App\Services\Stores\StoreService::qty($n); @endphp
<x-app-layout :title="'Issue against '.$document->reference">
    <x-slot name="header">Issue against a requisition</x-slot>
    @include('stores.partials.nav')

    <div class="card mb-4 p-4 text-sm">
        <p><a href="{{ route('documents.show', $document) }}" class="font-mono text-brand-700 hover:underline">{{ $document->reference }}</a>
            <span class="badge ml-1 {{ $document->store_status->badgeClasses() }}">{{ $document->store_status->label() }}</span></p>
        <p class="font-medium text-gray-900">{{ $document->subject }}</p>
        <p class="text-gray-600">Requested by {{ $document->creator?->name }} ({{ $document->directorate?->name ?? 'Office of the EC' }}) · approved {{ $document->approved_at?->format('j M Y') }}
            @if(! empty($document->meta['needed_by'])) · needed by {{ \Illuminate\Support\Carbon::parse($document->meta['needed_by'])->format('j M Y') }}@endif</p>
    </div>

    @if(! $store)
        <div class="card p-5 text-sm text-gray-600">Set up a store first.</div>
    @else
    <form method="GET" class="mb-3 flex flex-wrap items-end gap-2">
        <div><label for="store-switch" class="form-label">Issue from</label>
            <select id="store-switch" name="store" class="form-input" onchange="this.form.submit()">@foreach($stores as $s)<option value="{{ $s->id }}" @selected($s->id === $store->id)>{{ $s->name }}</option>@endforeach</select></div>
        <noscript><button class="btn-secondary">Change</button></noscript>
    </form>

    <form method="POST" action="{{ route('stores.requisitions.issue.store', $document) }}" class="space-y-4"
          x-data="{ stock: @js((object) $stock), avail(id) { return this.stock[id] ?? 0 } }">
        @csrf
        <input type="hidden" name="store_id" value="{{ $store->id }}">
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Items</h2><span class="text-xs text-gray-500">Leave a quantity at 0 to issue that line later</span></div>
            @error('lines')<p class="form-error px-4 pt-3">{{ $message }}</p>@enderror
            <div class="divide-y divide-gray-100">
                @foreach($lines as $id => $l)
                    @php $i = $loop->index; $done = $l['remaining'] <= 0; @endphp
                    <div class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-12 {{ $done ? 'bg-gray-50 text-gray-500' : '' }}" x-data="{ item: @js((string) ($l['item']?->id ?? '')) }">
                        <input type="hidden" name="lines[{{ $i }}][document_item_id]" value="{{ $id }}">
                        <div class="sm:col-span-4">
                            <p class="font-medium">{{ $l['line']->item_code ? $l['line']->item_code.' · ' : '' }}{{ $l['description'] }}</p>
                            <p class="text-xs text-gray-500">Requested {{ $q($l['requested']) }} {{ $l['line']->unit }} · issued {{ $q($l['issued']) }} · <strong>outstanding {{ $q($l['remaining']) }}</strong></p>
                        </div>
                        @if($done)
                            <p class="text-sm sm:col-span-8">Issued in full.</p>
                        @else
                            <div class="sm:col-span-5">
                                <label class="form-label text-xs" for="item-{{ $i }}">Store item</label>
                                <select id="item-{{ $i }}" name="lines[{{ $i }}][stock_item_id]" x-model="item" class="form-input mt-0">
                                    <option value="">Choose the matching item…</option>
                                    @foreach($items as $it)<option value="{{ $it->id }}">{{ $it->code }} — {{ $it->name }} ({{ $it->unit }})</option>@endforeach
                                </select>
                                <p class="mt-1 text-xs" :class="avail(item) > 0 ? 'text-gray-500' : 'text-red-700'" x-show="item" x-text="'In {{ $store->name }}: ' + avail(item).toLocaleString()"></p>
                            </div>
                            <div class="sm:col-span-3">
                                <label class="form-label text-xs" for="qty-{{ $i }}">Quantity to issue now</label>
                                <input id="qty-{{ $i }}" name="lines[{{ $i }}][quantity]" type="number" step="0.01" min="0" max="{{ $l['remaining'] }}"
                                       value="{{ old("lines.$i.quantity", $l['suggest']) }}" class="form-input mt-0">
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        <section class="card grid grid-cols-1 gap-4 p-4 sm:grid-cols-2">
            <div>
                <label for="issued_to_id" class="form-label">Issued to <span class="text-red-600">*</span></label>
                <select id="issued_to_id" name="issued_to_id" class="form-input">
                    @foreach($people as $p)<option value="{{ $p->id }}" @selected((int) old('issued_to_id', $document->created_by) === $p->id)>{{ $p->name }}{{ $p->designation ? ' — '.$p->designation : '' }}</option>@endforeach
                </select>
                <p class="form-help">They are asked to confirm in the e-Office that they received the items.</p>
            </div>
            <x-form.input name="collected_by" label="Collected by (if someone else)" :value="old('collected_by')" placeholder="Name of the messenger or officer" />
            <div class="sm:col-span-2">
                <label for="notes" class="form-label">Notes</label>
                <textarea id="notes" name="notes" rows="2" class="form-input">{{ old('notes') }}</textarea>
            </div>
        </section>

        <div class="flex flex-wrap gap-2"><button class="btn-primary">Issue and print the voucher</button><a href="{{ route('stores.requisitions.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
    @endif

    @if($previous->isNotEmpty())
        <section class="card mt-6">
            <div class="card-header"><h2 class="font-semibold">Already issued</h2></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach($previous as $v)
                    <li class="px-4 py-2"><a href="{{ route('stores.vouchers.show', $v) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $v->number }}</a> · {{ $v->occurred_at->format('j M Y') }} ·
                        {{ $v->lines->map(fn ($x) => $q($x->quantity).' '.$x->item->unit.' '.$x->item->name)->join(', ') }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <details class="card mt-6 p-4">
        <summary class="cursor-pointer text-sm font-medium text-red-700">Close what is left of this requisition</summary>
        <form method="POST" action="{{ route('stores.requisitions.close', $document) }}" class="mt-3 space-y-2">
            @csrf
            <label for="reason" class="form-label">Why (the requester is told)</label>
            <textarea id="reason" name="reason" rows="2" required minlength="5" class="form-input" placeholder="e.g. Out of stock; a new supply is expected in March. Please raise a new requisition then.">{{ old('reason') }}</textarea>
            @error('reason')<p class="form-error">{{ $message }}</p>@enderror
            <button class="btn-danger">Close the requisition</button>
        </form>
    </details>
</x-app-layout>
