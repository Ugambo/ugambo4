@php
    use App\Enums\StockVoucherKind as K;
    $q = fn ($n) => \App\Services\Stores\StoreService::qty($n);
    $isCount = $voucher->kind === K::Count;
@endphp
<x-app-layout :title="$voucher->number">
    <x-slot name="header">{{ $voucher->kind->label() }}</x-slot>
    @if(auth()->user()->canSeeStores()) @include('stores.partials.nav') @endif

    @if($canAcknowledge)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-md border-2 border-gold-400 bg-gold-50 p-4 text-sm">
            <p>These items were issued to you. Please confirm you received them, in the quantities shown.</p>
            <form method="POST" action="{{ route('stores.vouchers.acknowledge', $voucher) }}">@csrf<button class="btn-primary">I received these items</button></form>
        </div>
    @endif

    <section class="card mb-4">
        <div class="card-header">
            <div>
                <h2 class="font-mono font-semibold">{{ $voucher->number }}</h2>
                <p class="text-xs text-gray-500">{{ $voucher->occurred_at->format('l j F Y, H:i') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="badge {{ $voucher->status->badgeClasses() }}">{{ $voucher->status->label() }}</span>
                <a href="{{ route('stores.vouchers.pdf', $voucher) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Print (PDF)</a>
            </div>
        </div>
        <dl class="grid grid-cols-1 gap-x-6 gap-y-3 p-4 text-sm sm:grid-cols-3">
            <div><dt class="text-gray-500">{{ $voucher->kind === K::Transfer ? 'From store' : 'Store' }}</dt><dd class="font-medium">{{ $voucher->store->name }}</dd></div>
            @if($voucher->toStore)<div><dt class="text-gray-500">To store</dt><dd class="font-medium">{{ $voucher->toStore->name }}</dd></div>@endif
            @if($voucher->supplier)<div><dt class="text-gray-500">Supplier</dt><dd class="font-medium">{{ $voucher->supplier }}</dd></div>@endif
            @if($voucher->supplier_reference)<div><dt class="text-gray-500">Delivery note / invoice</dt><dd>{{ $voucher->supplier_reference }}</dd></div>@endif
            @if($voucher->order_reference)<div><dt class="text-gray-500">LPO / contract</dt><dd>{{ $voucher->order_reference }}</dd></div>@endif
            @if($voucher->inspected_by)<div><dt class="text-gray-500">Inspected and received by</dt><dd>{{ $voucher->inspected_by }}</dd></div>@endif
            @if($voucher->document)
                <div><dt class="text-gray-500">Against requisition</dt><dd><a href="{{ route('documents.show', $voucher->document) }}" class="font-mono text-brand-700 hover:underline">{{ $voucher->document->reference }}</a></dd></div>
            @endif
            @if($voucher->party)<div><dt class="text-gray-500">{{ $voucher->kind === K::Return ? 'Returned by' : 'Issued to' }}</dt><dd class="font-medium">{{ $voucher->party->name }}@if($voucher->directorate) <span class="text-gray-500">· {{ $voucher->directorate->abbreviation }}</span>@endif</dd></div>@endif
            @if($voucher->collected_by)<div><dt class="text-gray-500">Collected by</dt><dd>{{ $voucher->collected_by }}</dd></div>@endif
            @if($voucher->reason)<div><dt class="text-gray-500">Reason</dt><dd>{{ $voucher->reason->label() }}</dd></div>@endif
            <div><dt class="text-gray-500">Recorded by</dt><dd>{{ $voucher->recorder->name }}</dd></div>
            @if($voucher->kind === K::Issue)
                <div><dt class="text-gray-500">Receipt confirmed</dt><dd>{{ $voucher->acknowledged_at ? $voucher->acknowledged_at->format('j M Y, H:i').' by '.$voucher->acknowledger?->name : 'Not yet' }}</dd></div>
            @endif
            @if($voucher->decider)
                <div><dt class="text-gray-500">{{ $voucher->status->value === 'posted' ? 'Approved by' : 'Not approved by' }}</dt><dd>{{ $voucher->decider->name }}, {{ $voucher->decided_at->format('j M Y') }}@if($voucher->decision_note)<span class="block text-gray-600">“{{ $voucher->decision_note }}”</span>@endif</dd></div>
            @endif
            @if($voucher->notes)<div class="sm:col-span-3"><dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $voucher->notes }}</dd></div>@endif
        </dl>
    </section>

    <section class="card mb-4">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr>
                    <th>Code</th><th>Item</th><th>Unit</th>
                    @if($isCount)<th class="text-right">On record</th><th class="text-right">Counted</th><th class="text-right">Difference</th>
                    @else
                        @if($voucher->kind === K::Issue)<th class="text-right">Requested</th>@endif
                        <th class="text-right">Quantity</th><th class="text-right">Unit cost</th><th class="text-right">Value</th>
                    @endif
                    <th>Note</th>
                </tr></thead>
                <tbody>
                @foreach($voucher->lines as $line)
                    <tr>
                        <td class="font-mono text-xs"><a href="{{ auth()->user()->canSeeStores() ? route('stores.items.show', $line->item) : '#' }}" class="text-brand-700 hover:underline">{{ $line->item->code }}</a></td>
                        <td>{{ $line->item->name }}</td>
                        <td>{{ $line->item->unit }}</td>
                        @if($isCount)
                            <td class="text-right tabular-nums">{{ $q($line->system_quantity) }}</td>
                            <td class="text-right tabular-nums">{{ $q($line->counted_quantity) }}</td>
                            <td @class(['text-right tabular-nums font-semibold', 'text-red-700' => (float) $line->quantity < 0, 'text-brand-800' => (float) $line->quantity > 0])>{{ (float) $line->quantity > 0 ? '+' : '' }}{{ $q($line->quantity) }}</td>
                        @else
                            @if($voucher->kind === K::Issue)<td class="text-right tabular-nums text-gray-500">{{ $line->quantity_requested !== null ? $q($line->quantity_requested) : '—' }}</td>@endif
                            <td class="text-right tabular-nums font-medium">{{ (float) $line->quantity > 0 && $voucher->kind === K::Adjustment ? '+' : '' }}{{ $q($line->quantity) }}</td>
                            <td class="text-right tabular-nums">{{ $line->unit_cost !== null ? '₦'.number_format((float) $line->unit_cost, 2) : '—' }}</td>
                            <td class="text-right tabular-nums">{{ $line->unit_cost !== null ? '₦'.number_format(abs($line->value()), 2) : '—' }}</td>
                        @endif
                        <td class="text-gray-600">{{ $line->note }}</td>
                    </tr>
                @endforeach
                </tbody>
                @unless($isCount)
                    <tfoot><tr class="border-t-2 border-gray-300 font-semibold"><td colspan="{{ $voucher->kind === K::Issue ? 6 : 5 }}">Total</td><td class="text-right tabular-nums">₦{{ number_format((float) $voucher->total_value, 2) }}</td><td></td></tr></tfoot>
                @endunless
            </table>
        </div>
        @if($voucher->isPending())
            <p class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">Stock has not changed yet. {{ $isCount ? 'The differences' : 'These quantities' }} are applied when {{ $approver?->name ?? 'the approver' }} approves.</p>
        @endif
    </section>

    @if($voucher->attachments->isNotEmpty())
        <section class="card mb-4 p-4 text-sm">
            <h2 class="mb-2 font-semibold">Attachments</h2>
            <ul class="space-y-1">@foreach($voucher->attachments as $a)<li><a href="{{ route('stores.vouchers.attachment', [$voucher, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a> <span class="text-xs text-gray-500">{{ $a->humanSize() }}</span></li>@endforeach</ul>
        </section>
    @endif

    @if($canDecide)
        <section class="card p-4">
            <h2 class="mb-2 font-semibold">Your decision</h2>
            <p class="mb-3 text-sm text-gray-600">Approving posts {{ $isCount ? 'the differences' : 'these quantities' }} to stock{{ (float) $voucher->total_value ? '' : '' }}. You are recorded as the approver.</p>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <form method="POST" action="{{ route('stores.vouchers.approve', $voucher) }}" class="space-y-2">
                    @csrf
                    <label for="approve-note" class="form-label">Comment (optional)</label>
                    <textarea id="approve-note" name="decision_note" rows="2" class="form-input"></textarea>
                    <button class="btn-primary">Approve</button>
                </form>
                <form method="POST" action="{{ route('stores.vouchers.reject', $voucher) }}" class="space-y-2">
                    @csrf
                    <label for="reject-note" class="form-label">Why not (required to decline)</label>
                    <textarea id="reject-note" name="decision_note" rows="2" class="form-input"></textarea>
                    @error('decision_note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-danger">Do not approve</button>
                </form>
            </div>
            @error('decision')<p class="form-error mt-2">{{ $message }}</p>@enderror
        </section>
    @endif
</x-app-layout>
