<x-app-layout :title="$pr->number">
    <x-slot name="header">{{ $pr->title }}</x-slot>
    @include('procurement.partials.nav')
    @php $status = $pr->status->value; $naira = fn ($v) => '₦'.number_format((float) $v, 2); @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $pr->number }}</span>
        <span class="badge {{ $pr->status->badgeClasses() }}">{{ $pr->status->label() }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $pr->kind->label() }}</span>
        @if($pr->order)<a href="{{ route('procurement.orders.show', $pr->order) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="document" class="h-4 w-4" /> {{ $pr->order->kindLabel() }} {{ $pr->order->number }}</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Department</dt><dd>{{ $pr->directorate?->name }}@if($pr->department)<div class="text-xs text-gray-500">{{ $pr->department->name }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Raised by</dt><dd>{{ $pr->requester?->name }}<div class="text-xs text-gray-500">{{ $pr->created_at->format('j M Y, H:i') }}</div></dd></div>
                    <div><dt class="text-gray-500">Budget line</dt><dd>{{ $pr->budgetLine?->label() ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Needed by</dt><dd>{{ $pr->needed_by?->format('j M Y') ?? '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Why it is needed</dt><dd class="whitespace-pre-line">{{ $pr->justification }}</dd></div>
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Items</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>#</th><th>Description</th><th class="text-right">Quantity</th><th class="text-right">Estimated unit cost (₦)</th><th class="text-right">Amount (₦)</th></tr></thead>
                    <tbody>
                    @foreach($pr->lines as $l)
                        <tr><td>{{ $l->line_no }}</td><td class="min-w-48">{{ $l->description }}</td><td class="whitespace-nowrap text-right">{{ rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.') }} {{ $l->unit }}</td>
                            <td class="text-right">{{ number_format((float) $l->estimated_unit_cost, 2) }}</td><td class="text-right">{{ number_format((float) $l->amount, 2) }}</td></tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="4" class="text-right font-medium">Estimated total</td><td class="text-right font-semibold">{{ number_format((float) $pr->estimated_total, 2) }}</td></tr></tfoot>
                </table></div>
            </section>

            @if($pr->quotations->isNotEmpty())
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Quotations compared</h2>
                        <span class="text-xs text-gray-500">{{ $pr->quotations->count() }} received; {{ $minQuotes }} needed</span></div>
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th>Item</th>
                            @foreach($pr->quotations as $q)
                                <th class="min-w-36 text-right">{{ $q->supplier->name }}
                                    @if($q->id === $pr->awarded_quotation_id)<div><span class="badge bg-brand-100 text-brand-800">Awarded</span></div>
                                    @elseif((float) $q->total === (float) $lowest)<div><span class="badge bg-blue-100 text-blue-800">Lowest</span></div>@endif</th>
                            @endforeach</tr></thead>
                        <tbody>
                        @foreach($pr->lines as $l)
                            <tr><td class="min-w-40">{{ $l->description }}<div class="text-xs text-gray-500">{{ rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.') }} {{ $l->unit }}</div></td>
                                @foreach($pr->quotations as $q)<td class="text-right">{{ number_format((float) $q->priceFor($l->id), 2) }}<div class="text-xs text-gray-500">{{ number_format((float) $q->priceFor($l->id) * (float) $l->quantity, 2) }}</div></td>@endforeach</tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                            <tr><td class="font-medium">Total (₦)</td>@foreach($pr->quotations as $q)<td class="text-right font-semibold">{{ number_format((float) $q->total, 2) }}</td>@endforeach</tr>
                            <tr><td class="text-xs text-gray-500">Quotation</td>@foreach($pr->quotations as $q)<td class="text-right text-xs text-gray-500">{{ $q->reference ?: '—' }} · {{ $q->quoted_on->format('j M Y') }}{{ $q->delivery_days ? ' · '.$q->delivery_days.' days' : '' }}
                                @foreach($q->attachments as $a)<div><a href="{{ route('procurement.requests.attachment', [$pr, $a]) }}" class="text-brand-700 hover:underline">{{ \Illuminate\Support\Str::limit($a->original_name, 24) }}</a></div>@endforeach
                                @if($officer && $status === 'sourcing')
                                    <form method="POST" action="{{ route('procurement.requests.quotations.destroy', [$pr, $q]) }}" onsubmit="return confirm('Remove this quotation?')">@csrf @method('DELETE')<button class="text-red-700 hover:underline">Remove</button></form>
                                @endif</td>@endforeach</tr>
                        </tfoot>
                    </table></div>
                </section>
            @endif

            @if($officer && $status === 'sourcing')
                <form method="POST" action="{{ route('procurement.requests.quotations.store', $pr) }}" enctype="multipart/form-data" class="card card-body space-y-3 text-sm">@csrf
                    <p class="font-semibold">Record a quotation</p>
                    @if($suppliers->isEmpty())
                        <p class="text-gray-600">Every active supplier has quoted already. <a href="{{ route('procurement.suppliers.create') }}" class="text-brand-700 hover:underline">Add a supplier to the register</a>.</p>
                    @else
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                            <div class="sm:col-span-2"><label for="supplier_id" class="form-label">Supplier</label>
                                <select id="supplier_id" name="supplier_id" required class="form-input"><option value="">Choose…</option>
                                    @foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id') == $s->id)>{{ $s->name }}</option>@endforeach</select>
                                @error('supplier_id')<p class="form-error">{{ $message }}</p>@enderror</div>
                            <div><label for="reference" class="form-label">Their reference</label><input id="reference" name="reference" maxlength="60" value="{{ old('reference') }}" class="form-input"></div>
                            <div><label for="quoted_on" class="form-label">Dated</label><input id="quoted_on" name="quoted_on" type="date" required value="{{ old('quoted_on', today()->toDateString()) }}" class="form-input">
                                @error('quoted_on')<p class="form-error">{{ $message }}</p>@enderror</div>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            @foreach($pr->lines as $l)
                                <div><label for="price-{{ $l->id }}" class="form-label">Unit price for {{ $l->description }} ({{ rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.') }} {{ $l->unit }})</label>
                                    <input id="price-{{ $l->id }}" name="prices[{{ $l->id }}]" type="number" min="0" step="0.01" required value="{{ old('prices.'.$l->id) }}" class="form-input">
                                    @error('prices.'.$l->id)<p class="form-error">{{ $message }}</p>@enderror</div>
                            @endforeach
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div><label for="delivery_days" class="form-label">Days to deliver</label><input id="delivery_days" name="delivery_days" type="number" min="1" max="365" value="{{ old('delivery_days') }}" class="form-input"></div>
                            <div class="sm:col-span-2"><label for="attachments" class="form-label">The quotation (scan)</label><input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
                        </div>
                        <div><label for="notes" class="form-label">Notes</label><input id="notes" name="notes" maxlength="2000" value="{{ old('notes') }}" class="form-input"></div>
                        <div><button class="btn-primary btn-sm">Record the quotation</button></div>
                    @endif
                </form>
            @endif

            @include('procurement.partials.papers', ['attachments' => $pr->attachments, 'route' => 'procurement.requests.attachment', 'owner' => $pr])
            @include('procurement.partials.trail', ['events' => $pr->events])

            @if($pr->status->isOpen())
                <form method="POST" action="{{ route('procurement.requests.comment', $pr) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <label for="body" class="form-label">Write a message on the request</label>
                    <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <div><button class="btn-secondary btn-sm">Send</button></div>
                </form>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Estimated</dt><dd>{{ $naira($pr->estimated_total) }}</dd></div>
                    @if($pr->approved_amount !== null)<div class="flex justify-between gap-3"><dt class="text-gray-500">Approved</dt><dd class="font-medium">{{ $naira($pr->approved_amount) }}</dd></div>@endif
                    @if($pr->awardedQuotation)<div class="flex justify-between gap-3"><dt class="text-gray-500">Awarded</dt><dd>{{ $naira($pr->awardedQuotation->total) }}</dd></div>@endif
                    @if($pr->recommender)<div class="flex justify-between gap-3"><dt class="text-gray-500">Recommends</dt><dd class="text-right">{{ $pr->recommender->name }}@if($pr->recommended_at)<div class="text-xs text-gray-500">{{ $pr->recommended_at->format('j M Y') }}</div>@endif</dd></div>@endif
                    @if($pr->approval_level)<div class="flex justify-between gap-3"><dt class="text-gray-500">Approves</dt><dd class="text-right">{{ $pr->approver?->name ?? ucfirst(\App\Models\PurchaseRequest::levelLabel($pr->approval_level)) }}@if($pr->approved_at)<div class="text-xs text-gray-500">{{ $pr->approvedBy?->name }}, {{ $pr->approved_at->format('j M Y') }}</div>@endif</dd></div>@endif
                    @if($pr->checker)<div class="flex justify-between gap-3"><dt class="text-gray-500">Needs check</dt><dd class="text-right">{{ $pr->checker->name }}<div class="text-xs text-gray-500">{{ $pr->checked_at?->format('j M Y') }}</div></dd></div>@endif
                    @if($pr->awarder)<div class="flex justify-between gap-3"><dt class="text-gray-500">Awarded by</dt><dd class="text-right">{{ $pr->awarder->name }}<div class="text-xs text-gray-500">{{ $pr->awardedQuotation?->supplier?->name }}</div></dd></div>@endif
                </dl>
                @if($pr->award_note)<p class="mt-2 border-t border-gray-100 pt-2 text-xs text-gray-600"><span class="font-medium">Reason for the award:</span> {{ $pr->award_note }}</p>@endif
            </section>

            @if($budget)
                <section @class(['card card-body text-sm', 'border-red-300 bg-red-50' => $budget['exceeds']])>
                    <p class="font-semibold">Budget line</p>
                    <p class="text-gray-700">{{ $budget['line'] }}</p>
                    <p>{{ $naira($budget['available']) }} left this year{{ $budget['exceeds'] ? '; this is '.$naira($budget['amount'] - $budget['available']).' more than what is left.' : '.' }}</p>
                </section>
            @endif

            @if($canRecommend)
                <form method="POST" action="{{ route('procurement.requests.recommend', $pr) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Recommend</p>
                    <textarea name="note" rows="2" maxlength="5000" placeholder="Note (optional)" aria-label="Note" class="form-input"></textarea>
                    <button class="btn-primary btn-sm">Recommend for approval</button>
                </form>
                <form method="POST" action="{{ route('procurement.requests.reject', $pr) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Do not recommend</p>
                    <textarea name="note" rows="2" required maxlength="5000" placeholder="Why" aria-label="Why it is not recommended" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Return as not recommended</button>
                </form>
            @endif

            @if($canApprove)
                <form method="POST" action="{{ route('procurement.requests.approve', $pr) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $status === 'award_review' ? 'Approve the award' : 'Approve' }}</p>
                    @if($status === 'award_review')<p class="text-gray-600">{{ $pr->awardedQuotation?->supplier?->name }} at {{ $naira($pr->awardedQuotation?->total) }}, above the {{ $naira($pr->approved_amount) }} approved. The order is issued once you approve.</p>@endif
                    <textarea name="note" rows="2" maxlength="5000" placeholder="Note (optional)" aria-label="Note" class="form-input"></textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Approve</button>
                </form>
                <form method="POST" action="{{ route('procurement.requests.reject', $pr) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Do not approve</p>
                    <textarea name="note" rows="2" required maxlength="5000" placeholder="Why" aria-label="Why it is not approved" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">{{ $status === 'award_review' ? 'Return to Procurement' : 'Return as not approved' }}</button>
                </form>
            @endif

            @if($officer && $status === 'needs_check')
                <form method="POST" action="{{ route('procurement.requests.check', $pr) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Needs check</p>
                    <p class="text-gray-600">Does Stores already hold what is asked for?</p>
                    <label class="flex items-center gap-2"><input type="radio" name="outcome" value="procure" checked> Not held: collect quotations</label>
                    <label class="flex items-center gap-2"><input type="radio" name="outcome" value="store"> Held: supply it from Store and close</label>
                    <textarea name="note" rows="2" maxlength="5000" placeholder="Note (needed when it is supplied from Store)" aria-label="Note" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @endif

            @if($manager && $status === 'sourcing' && $pr->quotations->isNotEmpty())
                <form method="POST" action="{{ route('procurement.requests.award', $pr) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Award</p>
                    <select name="quotation_id" required aria-label="Quotation awarded" class="form-input">
                        @foreach($pr->quotations as $q)<option value="{{ $q->id }}" @selected((float) $q->total === (float) $lowest)>{{ $q->supplier->name }}: {{ $naira($q->total) }}</option>@endforeach</select>
                    <textarea name="note" rows="3" maxlength="5000" placeholder="Reason (needed with fewer than {{ $minQuotes }} quotations, or when not the lowest)" aria-label="Reason for the award" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror @error('quotation_id')<p class="form-error">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500">Within the approved {{ $naira($pr->approved_amount) }} the {{ $pr->kind->orderKind() === 'contract' ? 'contract' : 'LPO' }} is issued at once; above it, the award goes back for approval.</p>
                    <button class="btn-primary btn-sm">Award</button>
                </form>
            @endif

            @if($canCancel)
                <form method="POST" action="{{ route('procurement.requests.cancel', $pr) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Withdraw the request</p>
                    <textarea name="note" rows="2" required maxlength="5000" placeholder="Why" aria-label="Why it is withdrawn" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Withdraw</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
