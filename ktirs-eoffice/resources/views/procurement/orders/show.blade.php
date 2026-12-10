<x-app-layout :title="$order->number">
    <x-slot name="header">{{ $order->kindLabel() }} {{ $order->number }}</x-slot>
    @include('procurement.partials.nav')
    @php $pr = $order->request; $naira = fn ($v) => '₦'.number_format((float) $v, 2); $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 2), '0'), '.'); @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $order->status->badgeClasses() }}">{{ $order->status->label() }}</span>
        @if($order->isLate())<span class="badge bg-red-100 text-red-800">Late since {{ $order->due_on->format('j M') }}</span>@endif
        <div class="ml-auto flex flex-wrap gap-2">
            <a href="{{ route('procurement.orders.pdf', $order) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Print the {{ $order->kind === 'contract' ? 'award letter' : 'LPO' }}</a>
            <a href="{{ route('procurement.requests.show', $pr) }}" class="btn-secondary btn-sm">Request {{ $pr->number }}</a>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Supplier</dt><dd>@if($officer)<a href="{{ route('procurement.suppliers.show', $order->supplier) }}" class="text-brand-700 hover:underline">{{ $order->supplier->name }}</a>@else{{ $order->supplier->name }}@endif
                        <div class="text-xs text-gray-500">{{ $order->supplier->phone }}</div></dd></div>
                    <div><dt class="text-gray-500">For</dt><dd>{{ $pr->title }}<div class="text-xs text-gray-500">{{ $pr->directorate?->name }} · {{ $pr->requester?->name }}</div></dd></div>
                    <div><dt class="text-gray-500">Issued</dt><dd>{{ $order->issued_on->format('j M Y') }} · {{ $order->issuer?->name }}</dd></div>
                    <div><dt class="text-gray-500">{{ $goods ? 'Deliver by' : 'Complete by' }}</dt><dd @class(['font-medium text-red-700' => $order->isLate()])>{{ $order->due_on->format('j M Y') }}</dd></div>
                    @if($pr->budgetLine)<div><dt class="text-gray-500">Budget line</dt><dd>{{ $pr->budgetLine->label() }}</dd></div>@endif
                    @if($order->certifier)<div><dt class="text-gray-500">Certified completed</dt><dd>{{ $order->certifier->name }}, {{ $order->completed_at?->format('j M Y') }}<div class="whitespace-pre-line text-xs text-gray-600">{{ $order->completion_note }}</div></dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Items</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>#</th><th>Description</th><th class="text-right">Ordered</th><th class="text-right">Unit price (₦)</th><th class="text-right">Amount (₦)</th><th class="text-right">{{ $goods ? 'Received' : 'Done' }}</th>@if($officer && $order->status->isFulfilled())<th></th>@endif</tr></thead>
                    <tbody>
                    @foreach($order->lines as $l)
                        <tr><td>{{ $l->line_no }}</td><td class="min-w-48">{{ $l->description }}</td><td class="whitespace-nowrap text-right">{{ $qty($l->quantity) }} {{ $l->unit }}</td>
                            <td class="text-right">{{ number_format((float) $l->unit_price, 2) }}</td><td class="text-right">{{ number_format((float) $l->amount, 2) }}</td>
                            <td @class(['whitespace-nowrap text-right', 'text-gold-900' => $l->outstanding() > 0 && (float) $l->received_quantity > 0])>{{ $qty($l->received_quantity) }}</td>
                            @if($officer && $order->status->isFulfilled())<td class="whitespace-nowrap"><a href="{{ route('procurement.assets.create', ['order_line' => $l->id]) }}" class="text-xs text-brand-700 hover:underline">Enter as fixed asset</a></td>@endif</tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="4" class="text-right font-medium">Total</td><td class="text-right font-semibold">{{ number_format((float) $order->total, 2) }}</td><td></td>@if($officer && $order->status->isFulfilled())<td></td>@endif</tr></tfoot>
                </table></div>
            </section>

            @if($order->deliveries->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Deliveries</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($order->deliveries as $d)
                            <li class="space-y-1 px-4 py-3">
                                <div class="flex flex-wrap justify-between gap-2"><span class="font-medium">{{ $d->received_on->format('j M Y') }} into {{ $d->store?->name }}</span>
                                    <span class="text-xs text-gray-500">{{ $d->receiver?->name }}{{ $d->delivery_note ? ' · delivery note '.$d->delivery_note : '' }}</span></div>
                                <div class="text-gray-700">{{ $order->lines->filter(fn ($l) => isset($d->lines[$l->id]))->map(fn ($l) => $qty($d->lines[$l->id]).' '.($l->unit ?: '').' '.$l->description)->implode('; ') }}</div>
                                @if($d->stockVoucher)<div class="text-xs">Stores receipt @if(auth()->user()->canSeeStores())<a href="{{ route('stores.vouchers.show', $d->stockVoucher) }}" class="font-mono text-brand-700 hover:underline">{{ $d->stockVoucher->number }}</a>@else<span class="font-mono">{{ $d->stockVoucher->number }}</span>@endif</div>@endif
                                @if($d->notes)<div class="text-xs text-gray-600">{{ $d->notes }}</div>@endif
                                @foreach($d->attachments as $a)<div class="text-xs"><a href="{{ route('procurement.orders.attachment', [$order, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a></div>@endforeach
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if($receives)
                <form method="POST" action="{{ route('procurement.orders.receive', $order) }}" enctype="multipart/form-data" class="card card-body space-y-3 text-sm">@csrf
                    <p class="font-semibold">Receive goods</p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div><label for="store_id" class="form-label">Into store</label><select id="store_id" name="store_id" required class="form-input">@foreach($stores as $s)<option value="{{ $s->id }}" @selected(old('store_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
                        <div><label for="received_on" class="form-label">Received on</label><input id="received_on" name="received_on" type="date" required value="{{ old('received_on', today()->toDateString()) }}" class="form-input"></div>
                        <div><label for="delivery_note" class="form-label">Delivery note number</label><input id="delivery_note" name="delivery_note" maxlength="60" value="{{ old('delivery_note') }}" class="form-input"></div>
                    </div>
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th>Item</th><th class="text-right">Still to come</th><th class="w-28">Received now</th><th>Stock item (leave blank for an asset)</th></tr></thead>
                        <tbody>
                        @foreach($order->lines->filter(fn ($l) => $l->outstanding() > 0) as $l)
                            <tr><td class="min-w-40">{{ $l->description }}</td><td class="whitespace-nowrap text-right">{{ $qty($l->outstanding()) }} {{ $l->unit }}</td>
                                <td><input name="lines[{{ $l->id }}][quantity]" type="number" min="0" max="{{ $l->outstanding() }}" step="0.01" value="{{ old('lines.'.$l->id.'.quantity', $qty($l->outstanding())) }}" aria-label="Received now: {{ $l->description }}" class="form-input"></td>
                                <td><select name="lines[{{ $l->id }}][stock_item_id]" aria-label="Stock item for {{ $l->description }}" class="form-input"><option value="">Not a stock item</option>
                                    @foreach($items as $i)<option value="{{ $i->id }}" @selected(old('lines.'.$l->id.'.stock_item_id', $l->stock_item_id) == $i->id)>{{ $i->code }} {{ $i->name }}</option>@endforeach</select></td></tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    @error('lines')<p class="form-error">{{ $message }}</p>@enderror
                    @foreach($errors->getMessages() as $k => $m)@if(str_starts_with($k, 'lines.'))<p class="form-error">{{ $m[0] }}</p>@endif @endforeach
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div><label for="notes" class="form-label">Notes (inspection, shortages)</label><input id="notes" name="notes" maxlength="2000" value="{{ old('notes') }}" class="form-input"></div>
                        <div><label for="attachments" class="form-label">Delivery note (scan)</label><input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm"></div>
                    </div>
                    <p class="text-xs text-gray-500">Lines given a stock item are posted to the store as a Stores receipt at the order price. Equipment and furniture are entered in the fixed-asset register instead.</p>
                    <div><button class="btn-primary btn-sm">Record the delivery</button></div>
                </form>
            @endif

            @include('procurement.partials.papers', ['attachments' => $order->attachments, 'route' => 'procurement.orders.attachment', 'owner' => $order])
            @include('procurement.partials.trail', ['events' => $order->events])

            <form method="POST" action="{{ route('procurement.orders.comment', $order) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                <label for="body" class="form-label">Write a message on the order</label>
                <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                @error('body')<p class="form-error">{{ $message }}</p>@enderror
                <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                <div><button class="btn-secondary btn-sm">Send</button></div>
            </form>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Value</dt><dd class="font-medium">{{ $naira($order->total) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Approved</dt><dd>{{ $naira($pr->approved_amount) }}</dd></div>
                    @if($order->voucher)<div class="flex justify-between gap-3"><dt class="text-gray-500">Payment voucher</dt><dd class="text-right"><a href="{{ route('documents.show', $order->voucher) }}" class="text-brand-700 hover:underline">{{ $order->voucher->reference ?? 'Draft' }}</a>
                        <div class="text-xs text-gray-500">{{ $order->voucher->status->label() }}</div></dd></div>@endif
                    @if($order->assets->isNotEmpty())<div class="flex justify-between gap-3"><dt class="text-gray-500">Fixed assets</dt><dd><a href="{{ route('procurement.assets.index', ['q' => $order->assets->first()->name]) }}" class="text-brand-700 hover:underline">{{ $order->assets->count() }} entered</a></dd></div>@endif
                </dl>
            </section>

            @if($canCertify)
                <form method="POST" action="{{ route('procurement.orders.certify', $order) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Certify completion</p>
                    <p class="text-gray-600">Confirm that the {{ strtolower($pr->kind->label()) }} has been done to your satisfaction.</p>
                    <textarea name="note" rows="3" required maxlength="5000" placeholder="What was done, and any reservation" aria-label="Certificate" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Certificate or report" class="block w-full text-sm">
                    <button class="btn-primary btn-sm">Certify completed</button>
                </form>
            @elseif(! $goods && $order->status->isOutstanding())
                <section class="card card-body text-sm text-gray-600">Waiting for {{ $pr->directorate?->name }} to certify the {{ strtolower($pr->kind->label()) }} done.</section>
            @elseif($goods && $order->status->isOutstanding() && ! $receives)
                <section class="card card-body text-sm text-gray-600">The storekeeper records the goods when they arrive.</section>
            @endif

            @if($officer && $order->status->isFulfilled() && ! $order->voucher)
                <form method="POST" action="{{ route('procurement.orders.voucher', $order) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Payment</p>
                    <p class="text-gray-600">Prepares a draft payment voucher for {{ $pr->requester?->name ?? $pr->directorate?->name }} to check and send for approval, with {{ $order->supplier->name }} as payee{{ $order->supplier->bank_account ? '' : ' (no bank account is recorded for the supplier yet)' }}.</p>
                    @error('order')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Prepare the payment voucher</button>
                </form>
            @endif

            @if($manager && $order->status->value === 'issued' && $order->deliveries->isEmpty())
                <form method="POST" action="{{ route('procurement.orders.cancel', $order) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Cancel the order</p>
                    <textarea name="note" rows="2" required maxlength="5000" placeholder="Why (the request goes back to be awarded again)" aria-label="Why the order is cancelled" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Cancel the order</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
