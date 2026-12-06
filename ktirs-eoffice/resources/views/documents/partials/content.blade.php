{{-- The document itself, laid out like a printed memo. --}}
@php $meta = $document->meta ?? []; @endphp
<article class="card overflow-hidden">
    <header class="border-b-4 border-brand-700 bg-white px-4 py-4 text-center sm:px-6">
        <img src="{{ route('branding.logo') }}" alt="" class="mx-auto h-12 w-12 rounded-full object-contain">
        <p class="mt-1 text-xs font-bold uppercase tracking-wider text-brand-900">{{ \App\Models\Setting::get('org_name') }}</p>
        @if($document->directorate)<p class="text-xs text-gray-600">{{ $document->directorate->name }}@if($document->department) · {{ $document->department->name }}@endif</p>@endif
        <p class="mt-2 text-sm font-bold uppercase tracking-widest text-gray-900">{{ $document->type->label() }}</p>
    </header>

    <dl class="grid grid-cols-[6.5rem_1fr] gap-x-3 gap-y-1.5 border-b border-gray-100 px-4 py-4 text-sm sm:px-6">
        <dt class="text-gray-500">Ref.</dt><dd class="font-mono font-semibold">{{ $document->displayReference() }}</dd>
        <dt class="text-gray-500">Date</dt><dd>{{ ($document->sent_at ?? $document->created_at)->format('j F Y') }}</dd>
        <dt class="text-gray-500">From</dt>
        <dd>{{ $document->creator->name }}, {{ $document->creator->designation ?: $document->creator->rank->label() }}
            @if($document->composer)<span class="block text-xs text-gold-800">Prepared by {{ $document->composer->name }} on their behalf</span>@endif
        </dd>
        @if($document->addressedTo)<dt class="text-gray-500">To</dt><dd>{{ $document->addressedTo->name }}, {{ $document->addressedTo->designation ?: $document->addressedTo->rank->label() }}</dd>@endif
        @php $through = $document->plannedRoute()->slice(0, -1); @endphp
        @if($through->isNotEmpty())<dt class="text-gray-500">Through</dt><dd>{{ $through->pluck('name')->join(' → ') }}</dd>@endif
        @if($document->ccUsers->isNotEmpty())<dt class="text-gray-500">Copy</dt><dd>{{ $document->ccUsers->pluck('name')->join(', ') }}</dd>@endif
        @if($document->related)<dt class="text-gray-500">Refers to</dt><dd><a class="font-mono text-brand-700 hover:underline" href="{{ route('documents.show', $document->related) }}">{{ $document->related->reference }}</a></dd>@endif
        <dt class="text-gray-500">Subject</dt><dd class="font-semibold uppercase">{{ $document->subject }}</dd>
    </dl>

    <div class="space-y-4 px-4 py-4 sm:px-6">
        @if($document->type === \App\Enums\DocumentType::Voucher)
            <dl class="grid grid-cols-1 gap-2 rounded-md bg-gold-50 p-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">Payee</dt><dd class="font-medium">{{ $meta['payee_name'] ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Budget head</dt><dd class="font-medium">{{ $meta['budget_head'] ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Bank</dt><dd class="font-medium">{{ $meta['payee_bank'] ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Account</dt><dd class="font-mono">{{ $meta['payee_account'] ?? '—' }}</dd></div>
            </dl>
        @elseif($document->type === \App\Enums\DocumentType::StoreRequisition)
            <p class="text-sm"><span class="text-gray-500">Store:</span> <span class="font-medium">{{ $meta['store'] ?? '—' }}</span>
                @if(!empty($meta['needed_by']))· <span class="text-gray-500">Needed by:</span> <span class="font-medium">{{ \Illuminate\Support\Carbon::parse($meta['needed_by'])->format('j M Y') }}</span>@endif</p>
        @elseif($document->type === \App\Enums\DocumentType::LeaveApplication && ($leave ?? null))
            @php $d = fn ($k) => ! empty($meta[$k]) ? \Illuminate\Support\Carbon::parse($meta[$k]) : null; @endphp
            <dl class="grid grid-cols-2 gap-2 rounded-md bg-teal-50 p-3 text-sm sm:grid-cols-4">
                <div class="col-span-2"><dt class="text-gray-500">Leave applied for</dt><dd class="font-medium">{{ $leave['type']?->name ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Days</dt><dd class="font-medium">{{ $leave['days'] ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Balance before</dt><dd class="font-medium">{{ $leave['record'] ? '—' : ($leave['balance'] ?? 'As approved') }}</dd></div>
                <div><dt class="text-gray-500">From</dt><dd class="font-medium">{{ $d('start_date')?->format('D j M Y') ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">To</dt><dd class="font-medium">{{ $d('end_date')?->format('D j M Y') ?? '—' }}</dd></div>
                <div class="col-span-2"><dt class="text-gray-500">Relief officer</dt><dd class="font-medium">{{ $leave['relief']?->name ?? '—' }}</dd></div>
                @if(! empty($meta['contact_address']) || ! empty($meta['contact_phone']))
                    <div class="col-span-2 sm:col-span-4"><dt class="text-gray-500">Contact while away</dt><dd>{{ collect([$meta['contact_address'] ?? null, $meta['contact_phone'] ?? null])->filter()->join(' · ') }}</dd></div>
                @endif
            </dl>
            @if($leave['record'])
                @php $r = $leave['record']; @endphp
                <div @class(['rounded-md border-2 p-3 text-sm', 'border-brand-600 bg-brand-50' => $r->status === 'granted', 'border-gray-300 bg-gray-50' => $r->status !== 'granted'])>
                    <p class="font-semibold {{ $r->status === 'granted' ? 'text-brand-900' : 'text-gray-700' }}">{{ $r->status === 'granted' ? 'LEAVE GRANTED' : 'LEAVE CANCELLED' }}</p>
                    <p>{{ $r->type->name }}: {{ $r->days }} day(s), {{ $r->start_date->format('j M') }} to {{ $r->end_date->format('j M Y') }}. Resume duty on <strong>{{ $r->resumption_date->format('l j F Y') }}</strong>.</p>
                    @if($r->note)<p class="text-xs text-gray-600">{{ $r->note }}</p>@endif
                </div>
            @endif
        @elseif($document->type === \App\Enums\DocumentType::HrRequest)
            <p class="text-sm"><span class="text-gray-500">Request:</span> <span class="font-medium">{{ \App\Http\Controllers\DocumentController::HR_REQUEST_KINDS[$meta['request_kind'] ?? ''] ?? '—' }}</span>
                @if(! empty($meta['period_from']))· <span class="text-gray-500">Dates:</span> <span class="font-medium">{{ \Illuminate\Support\Carbon::parse($meta['period_from'])->format('j M Y') }}@if(! empty($meta['period_to'])) – {{ \Illuminate\Support\Carbon::parse($meta['period_to'])->format('j M Y') }}@endif</span>@endif</p>
        @elseif($document->type === \App\Enums\DocumentType::Report && (! empty($meta['period_from']) || ! empty($meta['period_to'])))
            <p class="text-sm"><span class="text-gray-500">Reporting period:</span> <span class="font-medium">
                {{ ! empty($meta['period_from']) ? \Illuminate\Support\Carbon::parse($meta['period_from'])->format('j M Y') : '…' }} –
                {{ ! empty($meta['period_to']) ? \Illuminate\Support\Carbon::parse($meta['period_to'])->format('j M Y') : '…' }}</span></p>
        @endif

        @if($document->type->hasItems() && $document->items->isNotEmpty())
            <div class="overflow-x-auto rounded-md border border-gray-200">
                <table class="table">
                    <thead><tr>
                        <th class="w-10">#</th>
                        @unless($document->type->hasAmounts())<th>Code</th>@endunless
                        <th>Description</th>
                        @unless($document->type->hasAmounts())<th>Unit</th>@endunless
                        <th class="text-right">Qty</th>
                        @if($document->type->hasAmounts())<th class="text-right">Unit price</th><th class="text-right">Amount</th>@endif
                    </tr></thead>
                    <tbody>
                    @foreach($document->items as $item)
                        <tr>
                            <td>{{ $item->line_no }}</td>
                            @unless($document->type->hasAmounts())<td class="font-mono text-xs">{{ $item->item_code }}</td>@endunless
                            <td>{{ $item->description }}</td>
                            @unless($document->type->hasAmounts())<td>{{ $item->unit }}</td>@endunless
                            <td class="text-right">{{ $item->quantity !== null ? rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') : '' }}</td>
                            @if($document->type->hasAmounts())
                                <td class="text-right">{{ $item->unit_price !== null ? number_format((float) $item->unit_price, 2) : '' }}</td>
                                <td class="text-right font-medium">{{ $item->amount !== null ? number_format((float) $item->amount, 2) : '' }}</td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                    @if($document->type->hasAmounts())
                        <tfoot><tr class="border-t-2 border-gray-300"><td colspan="4" class="text-right font-semibold">Total</td><td class="text-right font-bold">₦{{ number_format((float) $document->total_amount, 2) }}</td></tr></tfoot>
                    @endif
                </table>
            </div>
        @endif

        @if($document->body)
            <div class="trix-content prose-sm max-w-none text-[15px] leading-relaxed text-gray-900">{!! $document->body !!}</div>
        @endif

        <div class="pt-2 text-sm">
            <p class="font-semibold">{{ $document->creator->name }}</p>
            <p class="text-gray-600">{{ $document->creator->designation ?: $document->creator->rank->label() }}</p>
        </div>

        @if($document->attachments->isNotEmpty())
            <div class="border-t border-gray-100 pt-3">
                <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">Attachments</p>
                <ul class="space-y-1 text-sm">
                    @foreach($document->attachments as $a)
                        <li class="flex flex-wrap items-center gap-2">
                            <span>📎</span>
                            <a href="{{ route('attachments.show', $a) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a>
                            <span class="text-xs text-gray-500">{{ $a->humanSize() }}</span>
                            @if($a->isImage() || $a->mime === 'application/pdf')
                                <a href="{{ route('attachments.show', [$a, 'inline' => 1]) }}" target="_blank" rel="noopener" class="text-xs text-gray-600 underline">view</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    @if($document->status === \App\Enums\DocumentStatus::Approved && $document->finalApprover)
        <div class="border-t border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-900 sm:px-6">
            ✔ Approved by <strong>{{ $document->finalApprover->name }}</strong> ({{ $document->finalApprover->designation ?: $document->finalApprover->rank->label() }}) on {{ $document->approved_at->format('j M Y, H:i') }}
            @if($document->finalApprover->isEc())<span class="font-semibold">— final approval</span>@endif
        </div>
    @elseif($document->status === \App\Enums\DocumentStatus::Rejected)
        <div class="border-t border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 sm:px-6">✖ Rejected. See the reason in the minute trail.</div>
    @endif
</article>
