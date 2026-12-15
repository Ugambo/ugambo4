{{-- The document itself, laid out like a printed memo. --}}
@php
    use App\Enums\DocumentType;
    $meta = $document->meta ?? [];
    $isIncoming = $document->type === DocumentType::Incoming;
    $isOutgoing = $document->type === DocumentType::Outgoing;
    $scans = $isIncoming ? $document->attachments->where('category', 'scan') : collect();
    $otherFiles = $document->attachments->reject(fn ($a) => $scans->contains('id', $a->id));
@endphp
<article class="card overflow-hidden">
    <header class="border-b-4 border-brand-700 bg-white px-4 py-4 text-center sm:px-6">
        <img src="{{ route('branding.logo') }}" alt="" class="mx-auto h-12 w-12 rounded-full object-contain">
        <p class="mt-1 text-xs font-bold uppercase tracking-wider text-brand-900">{{ \App\Models\Setting::get('org_name') }}</p>
        @if($document->directorate)<p class="text-xs text-gray-600">{{ $document->directorate->name }}@if($document->department) · {{ $document->department->name }}@endif</p>@endif
        <p class="mt-2 text-sm font-bold uppercase tracking-widest text-gray-900">{{ $document->type->label() }}</p>
    </header>

    <dl class="grid grid-cols-[6.5rem_1fr] gap-x-3 gap-y-1.5 border-b border-gray-100 px-4 py-4 text-sm sm:px-6">
        <dt class="text-gray-500">Ref.</dt><dd class="font-mono font-semibold">{{ $document->displayReference() }}</dd>
        @if($document->file && auth()->user()?->can('view', $document->file))
            <dt class="text-gray-500">File</dt>
            <dd><a href="{{ route('files.show', $document->file) }}" class="font-mono text-xs font-semibold text-brand-800 hover:underline">{{ $document->file->file_number }}</a> <span class="text-gray-700">{{ $document->file->title }}</span></dd>
        @endif
        @if($isIncoming)
            <dt class="text-gray-500">Received</dt><dd>{{ $document->received_at?->format('j F Y, H:i') }}@if($document->received_via) <span class="text-gray-500">· {{ $document->received_via->label() }}</span>@endif</dd>
            <dt class="text-gray-500">From</dt>
            <dd><span class="font-medium">{{ $document->external_party }}</span>
                @if(! empty($meta['sender_name']))<span class="block">{{ $meta['sender_name'] }}</span>@endif
                @if(! empty($meta['sender_address']) || ! empty($meta['sender_contact']))<span class="block text-xs text-gray-500">{{ collect([$meta['sender_address'] ?? null, $meta['sender_contact'] ?? null])->filter()->join(' · ') }}</span>@endif
            </dd>
            @if($document->external_reference || $document->external_date)
                <dt class="text-gray-500">Their ref.</dt><dd>{{ $document->external_reference ?? '—' }}@if($document->external_date) <span class="text-gray-500">· dated {{ $document->external_date->format('j M Y') }}</span>@endif</dd>
            @endif
            @if($document->addressedTo)<dt class="text-gray-500">Sent to</dt><dd>{{ $document->addressedTo->name }}, {{ $document->addressedTo->designation ?: $document->addressedTo->rank->label() }}</dd>@endif
        @else
            <dt class="text-gray-500">Date</dt><dd>{{ ($document->sent_at ?? $document->created_at)->format('j F Y') }}</dd>
            @if($isOutgoing)
                <dt class="text-gray-500">To</dt>
                <dd>
                    @foreach(array_filter([trim(($meta['recipient_name'] ?? '').(! empty($meta['recipient_title']) ? ', '.$meta['recipient_title'] : ''), ', '), $meta['recipient_organisation'] ?? null]) as $line)<span class="block @if($loop->first) font-medium @endif">{{ $line }}</span>@endforeach
                    @if(! empty($meta['recipient_address']))<span class="block whitespace-pre-line text-gray-600">{{ $meta['recipient_address'] }}</span>@endif
                    @if(! empty($meta['recipient_email']))<span class="block text-xs text-gray-500">{{ $meta['recipient_email'] }}</span>@endif
                </dd>
                @if(! empty($meta['their_reference']))<dt class="text-gray-500">Your ref.</dt><dd>{{ $meta['their_reference'] }}@if(! empty($meta['their_date'])) <span class="text-gray-500">· {{ \Illuminate\Support\Carbon::parse($meta['their_date'])->format('j M Y') }}</span>@endif</dd>@endif
                <dt class="text-gray-500">Drafted by</dt><dd>{{ $document->creator->name }}, {{ $document->creator->designation ?: $document->creator->rank->label() }}</dd>
                @if($document->addressedTo)<dt class="text-gray-500">To sign</dt><dd>{{ $document->addressedTo->name }}, {{ $document->addressedTo->designation ?: $document->addressedTo->rank->label() }}</dd>@endif
            @else
                <dt class="text-gray-500">From</dt>
                <dd>{{ $document->creator->name }}, {{ $document->creator->designation ?: $document->creator->rank->label() }}
                    @if($document->composer)<span class="block text-xs text-gold-800">Prepared by {{ $document->composer->name }} on their behalf</span>@endif
                </dd>
                @if($document->addressedTo)<dt class="text-gray-500">To</dt><dd>{{ $document->addressedTo->name }}, {{ $document->addressedTo->designation ?: $document->addressedTo->rank->label() }}</dd>@endif
            @endif
        @endif
        @php $through = $document->plannedRoute()->slice(0, -1); @endphp
        @if($through->isNotEmpty())<dt class="text-gray-500">Through</dt><dd>{{ $through->pluck('name')->join(' → ') }}</dd>@endif
        @if($document->ccUsers->isNotEmpty())<dt class="text-gray-500">Copy</dt><dd>{{ $document->ccUsers->pluck('name')->join(', ') }}</dd>@endif
        @if($document->related)<dt class="text-gray-500">Refers to</dt><dd><a class="font-mono text-brand-700 hover:underline" href="{{ route('documents.show', $document->related) }}">{{ $document->related->reference }}</a></dd>@endif
        <dt class="text-gray-500">Subject</dt><dd class="font-semibold uppercase">{{ $document->subject }}</dd>
    </dl>

    <div class="space-y-4 px-4 py-4 sm:px-6">
        @if($isIncoming)
            <section aria-label="Scanned letter" class="rounded-md border border-indigo-200 bg-indigo-50/50 p-3">
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-indigo-900">Scanned letter</p>
                @forelse($scans as $a)
                    @if($a->isImage())
                        <a href="{{ route('attachments.show', [$a, 'inline' => 1]) }}" target="_blank" rel="noopener" class="mb-2 block">
                            <img src="{{ route('attachments.show', [$a, 'inline' => 1]) }}" alt="Page {{ $loop->iteration }} of the letter" class="w-full rounded border border-gray-200 bg-white" loading="lazy">
                        </a>
                    @else
                        <div class="mb-2 flex flex-wrap items-center gap-3 rounded border border-gray-200 bg-white p-3">
                            <x-icon name="document" class="h-8 w-8 text-indigo-700" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium">{{ $a->original_name }}</p>
                                <p class="text-xs text-gray-500">{{ $a->humanSize() }} <x-text-status :attachment="$a" class="ml-1" /></p>
                            </div>
                            <a href="{{ route('attachments.show', [$a, 'inline' => 1]) }}" target="_blank" rel="noopener" class="btn-primary btn-sm">Read the letter</a>
                            <a href="{{ route('attachments.show', $a) }}" class="btn-secondary btn-sm">Download</a>
                        </div>
                    @endif
                @empty
                    <p class="text-sm text-gray-600">No scan on record.</p>
                @endforelse
                @if(! empty($meta['enclosures']))<p class="text-xs text-gray-600">Enclosures kept at Registry: {{ $meta['enclosures'] }}</p>@endif
            </section>
            @if($document->body)<p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Registry summary</p>@endif
        @elseif($document->type === \App\Enums\DocumentType::Voucher)
            <dl class="grid grid-cols-1 gap-2 rounded-md bg-gold-50 p-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">Payee</dt><dd class="font-medium">{{ $meta['payee_name'] ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ $document->budget_line_id ? 'Budget line' : 'Budget head' }}</dt><dd class="font-medium">{{ $meta['budget_head'] ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Bank</dt><dd class="font-medium">{{ $meta['payee_bank'] ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Account</dt><dd class="font-mono">{{ $meta['payee_account'] ?? '—' }}</dd></div>
            </dl>
            @php
                $budgetCheck = ! $document->isDraft() && ($document->pay_status === null || $document->pay_status->isOpen()) ? app(\App\Services\Finance\BudgetService::class)->check($document) : null;
                $voucherPayments = $document->pay_status ? $document->payments()->get() : collect();
            @endphp
            @if($budgetCheck)
                <p @class(['rounded-md border p-3 text-sm', 'border-red-300 bg-red-50 text-red-900' => $budgetCheck['exceeds'], 'border-gray-200 bg-gray-50 text-gray-700' => ! $budgetCheck['exceeds']])>
                    @if($budgetCheck['exceeds'])<strong>Over budget.</strong>@endif
                    Left on {{ $budgetCheck['line']->code }} {{ $budgetCheck['line']->name }} this year: <strong>₦{{ number_format($budgetCheck['available'], 2) }}</strong>;
                    this voucher: <strong>₦{{ number_format($budgetCheck['amount'], 2) }}</strong>.
                    @if($budgetCheck['exceeds']) A supplementary budget or a virement is needed before it is paid.@endif
                </p>
            @endif
            @if($document->pay_status)
                <div class="rounded-md border border-gold-200 bg-gold-50/60 p-3 text-sm">
                    <p class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-gold-900">With Finance &amp; Accounts:</span>
                        <span class="badge {{ $document->pay_status->badgeClasses() }}">{{ $document->pay_status->label() }}</span>
                        @if(auth()->user() && app(\App\Services\Finance\PaymentService::class)->mayRecord(auth()->user(), $document))
                            <a href="{{ route('finance.payments.create', $document) }}" class="btn-primary btn-sm ml-auto">Record payment</a>
                        @endif
                    </p>
                    @php $auditCheck = \App\Models\VoucherAuditCheck::with('auditQuery', 'checker')->where('document_id', $document->id)->first(); @endphp
                    @if($auditCheck)
                        <p class="mt-1 text-xs">
                            <span class="font-semibold">Internal Audit:</span>
                            @if($auditCheck->isPassed())
                                passed for payment by {{ $auditCheck->checker?->name }} on {{ $auditCheck->checked_at?->format('j M Y') }}.
                            @elseif($auditCheck->status === 'queried')
                                <span class="text-red-800">held: queried</span>
                                @if($auditCheck->auditQuery && \App\Support\InternalAuditAccess::canSeeQuery(auth()->user(), $auditCheck->auditQuery))
                                    (<a href="{{ route('internal-audit.queries.show', $auditCheck->auditQuery) }}" class="font-mono text-brand-700 hover:underline">{{ $auditCheck->auditQuery->number }}</a>)
                                @endif. It is paid once the query is closed and the voucher passed.
                            @else
                                waiting for the check before payment.
                            @endif
                        </p>
                    @endif
                    @if($voucherPayments->isNotEmpty())
                        <ul class="mt-2 space-y-1">
                            @foreach($voucherPayments as $pay)
                                <li @class(['line-through text-gray-500' => $pay->isReversed()])>
                                    @if(auth()->user()?->canSeeFinance())<a href="{{ route('finance.payments.show', $pay) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $pay->number }}</a>@else<span class="font-mono text-xs">{{ $pay->number }}</span>@endif
                                    · {{ $pay->paid_on->format('j M Y') }} · ₦{{ number_format($pay->gross_amount, 2) }} (net ₦{{ number_format($pay->net_amount, 2) }}) · {{ $pay->method->label() }}
                                    @if($pay->isReversed())<span class="no-underline">· reversed</span>@endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
        @elseif($document->type === \App\Enums\DocumentType::StoreRequisition)
            <p class="text-sm"><span class="text-gray-500">Store:</span> <span class="font-medium">{{ $meta['store'] ?? '—' }}</span>
                @if(!empty($meta['needed_by']))· <span class="text-gray-500">Needed by:</span> <span class="font-medium">{{ \Illuminate\Support\Carbon::parse($meta['needed_by'])->format('j M Y') }}</span>@endif</p>
            @if($document->store_status)
                @php $issues = $document->storeIssues()->orderBy('id')->get(); @endphp
                <div class="rounded-md border border-orange-200 bg-orange-50/60 p-3 text-sm">
                    <p class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-orange-900">With the store:</span>
                        <span class="badge {{ $document->store_status->badgeClasses() }}">{{ $document->store_status->label() }}</span>
                        @if(auth()->user()?->canManageStores() && $document->store_status->isOpen())
                            <a href="{{ route('stores.requisitions.issue', $document) }}" class="btn-primary btn-sm ml-auto">Issue items</a>
                        @endif
                    </p>
                    @if($issues->isNotEmpty())
                        <ul class="mt-2 space-y-1">
                            @foreach($issues as $v)
                                <li><a href="{{ route('stores.vouchers.show', $v) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $v->number }}</a>
                                    · {{ $v->occurred_at->format('j M Y') }}
                                    · {{ $v->acknowledged_at ? 'received '.$v->acknowledged_at->format('j M') : 'receipt not yet confirmed' }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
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

        @if($isIncoming)
            <p class="pt-2 text-xs text-gray-500">Logged by {{ $document->creator->name }} (Registry). The original is kept at Registry.</p>
        @elseif($isOutgoing)
            @php $signatory = $document->signatures->where('kind', 'approval')->last(); @endphp
            <div class="pt-2 text-sm">
                <p class="font-semibold">{{ $signatory?->signer_name ?? $document->addressedTo?->name }}</p>
                <p class="text-gray-600">{{ $signatory?->signer_designation ?? ($document->addressedTo?->designation ?: $document->addressedTo?->rank->label()) }}</p>
                @unless($signatory)<p class="text-xs text-gold-800">Not yet signed</p>@endunless
            </div>
        @else
            <div class="pt-2 text-sm">
                <p class="font-semibold">{{ $document->creator->name }}</p>
                <p class="text-gray-600">{{ $document->creator->designation ?: $document->creator->rank->label() }}</p>
            </div>
        @endif

        @if($otherFiles->isNotEmpty())
            <div class="border-t border-gray-100 pt-3">
                <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">Attachments</p>
                <ul class="space-y-1 text-sm">
                    @foreach($otherFiles as $a)
                        <li class="flex flex-wrap items-center gap-2">
                            <span>📎</span>
                            <a href="{{ route('attachments.show', $a) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a>
                            <span class="text-xs text-gray-500">{{ $a->humanSize() }}</span>
                            <x-text-status :attachment="$a" />
                            @if($a->isImage() || $a->mime === 'application/pdf')
                                <a href="{{ route('attachments.show', [$a, 'inline' => 1]) }}" target="_blank" rel="noopener" class="text-xs text-gray-600 underline">view</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    @if($isOutgoing && ($dispatch ?? null))
        <div class="border-t border-cyan-200 bg-cyan-50 px-4 py-3 text-sm text-cyan-900 sm:px-6">
            <span class="badge {{ $dispatch->status->badgeClasses() }}">{{ $dispatch->status->label() }}</span>
            @if($dispatch->dispatched_at) {{ $dispatch->method?->label() }} on {{ $dispatch->dispatched_at->format('j M Y') }}.@endif
            @if($dispatch->delivered_at && $dispatch->status->value === 'delivered') Received {{ $dispatch->delivered_at->format('j M Y') }}@if($dispatch->received_by_name) by {{ $dispatch->received_by_name }}@endif.@endif
            <a href="{{ route('dispatch.show', $dispatch) }}" class="ml-1 font-medium underline">Dispatch record {{ $dispatch->dispatch_number }}</a>
        </div>
    @endif

    @if($document->status === \App\Enums\DocumentStatus::Approved && $document->finalApprover)
        <div class="border-t border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-900 sm:px-6">
            ✔ Approved by <strong>{{ $document->finalApprover->name }}</strong> ({{ $document->finalApprover->designation ?: $document->finalApprover->rank->label() }}) on {{ $document->approved_at->format('j M Y, H:i') }}
            @if($document->finalApprover->isEc())<span class="font-semibold">— final approval</span>@endif
        </div>
    @elseif($document->status === \App\Enums\DocumentStatus::Rejected)
        <div class="border-t border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 sm:px-6">✖ Rejected. See the reason in the minute trail.</div>
    @endif
</article>
