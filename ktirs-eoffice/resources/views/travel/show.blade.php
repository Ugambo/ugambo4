@php $n = fn ($v) => \App\Models\TravelRequest::naira($v); @endphp
<x-app-layout :title="$t->number">
    <x-slot name="header">Travel: {{ $t->destination }}</x-slot>
    @include('travel.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $t->number }}</span>
        <span class="badge {{ $t->stateClasses() }}">{{ $t->stateLabel() }}</span>
        <span class="ml-auto flex flex-wrap gap-2">
            @if($t->status->live() || $t->status->value === 'retired')
                <a href="{{ route('travel.approval', $t) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Approval to travel</a>
            @endif
            @if($t->submitted_at && in_array($t->status->value, ['retiring', 'retired'], true))
                <a href="{{ route('travel.statement', $t) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Retirement statement</a>
            @endif
        </span>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Officer</dt><dd>{{ $t->traveller->name }} <span class="text-xs text-gray-500">({{ $t->traveller->staff_id }})</span>
                        <div class="text-xs text-gray-500">{{ $t->traveller->designation ?: $t->traveller->rank->label() }} · GL {{ str_pad((string) $t->grade_level, 2, '0', STR_PAD_LEFT) }}</div>
                        @if($t->created_by !== $t->traveller_id)<div class="text-xs text-gray-500">Asked by {{ $t->creator->name }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">When</dt><dd>{{ $t->period() }} <span class="text-xs text-gray-500">({{ $t::nightsLabel($t->nights) }})</span></dd></div>
                    <div><dt class="text-gray-500">Destination</dt><dd>{{ $t->destination }}<div class="text-xs text-gray-500">{{ $t->scopeLabel() }}@if($t->distance_km){{ ' · '.number_format($t->distance_km).' km there and back' }}@endif</div></dd></div>
                    <div><dt class="text-gray-500">Means of travel</dt><dd>{{ $t->modeLabel() }}</dd></div>
                    @if($t->reason)<div class="sm:col-span-2"><dt class="text-gray-500">Reason</dt><dd>{{ $t->reason->name }}</dd></div>@endif
                    <div class="sm:col-span-2"><dt class="text-gray-500">Purpose</dt><dd class="whitespace-pre-line">{{ $t->purpose }}</dd></div>
                    @if($t->document)
                        <div class="sm:col-span-2"><dt class="text-gray-500">Invitation</dt><dd>
                            @if($canSeeDocument)<a href="{{ route('documents.show', $t->document) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $t->document->reference }}</a>@else<span class="font-mono text-xs">{{ $t->document->reference }}</span>@endif
                            {{ $t->document->subject }}</dd></div>
                    @endif
                    @if($t->diaryEntry)
                        <div class="sm:col-span-2"><dt class="text-gray-500">Diary</dt><dd><a href="{{ route('diary.entries.show', $t->diaryEntry) }}" class="text-brand-700 hover:underline">Away: {{ $t->diaryEntry->timeRange() }}</a>
                            @if($t->diaryEntry->isCancelled())<span class="text-xs text-gray-500">(cancelled)</span>@endif</dd></div>
                    @endif
                    @if($t->closing_note)
                        <div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">{{ $t->status->value === 'rejected' ? 'Why it was not approved' : 'Why it was cancelled' }}</dt><dd class="whitespace-pre-line">{{ $t->closing_note }}</dd></div>
                    @endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Money</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th></th><th class="text-right">Approved</th>@if($t->submitted_at)<th class="text-right">Spent</th>@endif</tr></thead>
                    <tbody>
                        <tr><td>Allowance <span class="text-xs text-gray-500">({{ $t->allowanceBasis() }}@if($t->submitted_at && $t->actual_nights !== $t->nights){{ '; on return: '.$t->allowanceBasis($t->actual_nights) }}@endif)</span></td>
                            <td class="text-right tabular-nums">{{ $n($t->allowance) }}</td>@if($t->submitted_at)<td class="text-right tabular-nums">{{ $n($t->actual_allowance) }}</td>@endif</tr>
                        <tr><td>Fare</td><td class="text-right tabular-nums">{{ $n($t->fare) }}</td>@if($t->submitted_at)<td class="text-right tabular-nums">{{ $n($t->actual_fare) }}</td>@endif</tr>
                        <tr><td>Other costs @if($t->other_note)<span class="text-xs text-gray-500">({{ $t->other_note }})</span>@endif</td>
                            <td class="text-right tabular-nums">{{ $n($t->other_costs) }}</td>@if($t->submitted_at)<td class="text-right tabular-nums">{{ $n($t->actual_other) }}</td>@endif</tr>
                        <tr class="font-semibold"><td>Total</td><td class="text-right tabular-nums">{{ $n($t->estimate) }}</td>@if($t->submitted_at)<td class="text-right tabular-nums">{{ $n($t->actual_total) }}</td>@endif</tr>
                        <tr><td>Advance asked for</td><td class="text-right tabular-nums">{{ $n($t->advance_requested) }}</td>@if($t->submitted_at)<td></td>@endif</tr>
                        @if($t->advance_paid !== null)
                            <tr><td>Advance paid <span class="text-xs text-gray-500">({{ $t->advance_paid_on->format('j M Y') }}, {{ $t->advance_reference }}, {{ $t->advancer?->name }})</span></td>
                                <td class="text-right tabular-nums">{{ $n($t->advance_paid) }}</td>@if($t->submitted_at)<td></td>@endif</tr>
                        @endif
                    </tbody>
                </table></div>
                @if($balanceText)
                    <p class="border-t border-gray-100 px-4 py-3 text-sm">Balance: <strong>{{ ucfirst($balanceText) }}</strong>
                        @if($t->settled_reference)<span class="text-gray-500"> · settled {{ $t->settled_on?->format('j M Y') }}, {{ $t->settled_reference }}</span>@endif</p>
                @elseif($t->status->live())
                    <p class="border-t border-gray-100 px-4 py-3 text-sm text-gray-600">Report and retire within {{ (int) \App\Models\Setting::get('travel_retire_days', 10) }} working days of return: by <strong>{{ $t->retireBy()->format('D j M Y') }}</strong>.</p>
                @endif
            </section>

            @if($t->report)
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Report of the trip</h2></div>
                    <div class="card-body whitespace-pre-line text-sm">{{ $t->report }}</div>
                </section>
            @endif

            @if($t->attachments->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Papers</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($t->attachments as $a)
                            <li class="flex items-center justify-between gap-2 px-4 py-2">
                                <a href="{{ route('travel.attachment', [$t, $a]) }}" class="min-w-0 truncate text-brand-700 hover:underline">{{ $a->original_name }}</a>
                                <span class="whitespace-nowrap text-xs text-gray-500">{{ $a->category === 'receipt' ? 'Receipt' : 'Invitation or paper' }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">History</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($t->events as $e)
                        <li class="px-4 py-2"><span class="font-medium">{{ $e->kindLabel() }}</span> · {{ $e->user?->name }} <span class="text-xs text-gray-500">{{ $e->created_at->format('j M Y, g:i a') }}</span>
                            @if($e->body)<div class="whitespace-pre-line text-gray-700">{{ $e->body }}</div>@endif</li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($t->status->pending())
                <div class="card card-body text-sm">
                    @if($t->status->value === 'recommendation')Waiting for <strong>{{ $t->recommender?->name }}</strong> to recommend, then {{ $t->approver?->name }} to approve.
                    @else Waiting for <strong>{{ $t->approver?->name }}</strong> to approve.@endif
                </div>
            @endif

            @if($canRecommend)
                <form method="POST" action="{{ route('travel.recommend', $t) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Recommend</p>
                    <input name="note" maxlength="1000" placeholder="Note (optional)" aria-label="Note" class="form-input">
                    <button class="btn-primary btn-sm"><x-icon name="check" class="h-4 w-4" /> Recommend</button>
                </form>
            @endif
            @if($canApprove)
                <form method="POST" action="{{ route('travel.approve', $t) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Approve</p>
                    <input name="note" maxlength="1000" placeholder="Note (optional)" aria-label="Note" class="form-input">
                    <button class="btn-primary btn-sm"><x-icon name="check" class="h-4 w-4" /> Approve</button>
                </form>
            @endif
            @if($canRecommend || $canApprove)
                <form method="POST" action="{{ route('travel.reject', $t) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $canApprove ? 'Do not approve' : 'Do not recommend' }}</p>
                    <textarea name="reason" rows="2" required maxlength="1000" placeholder="Why" aria-label="Reason" class="form-input"></textarea>
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">{{ $canApprove ? 'Do not approve' : 'Do not recommend' }}</button>
                </form>
            @endif

            @if($canPay)
                <form method="POST" action="{{ route('travel.advance', $t) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Record the advance paid</p>
                    <label for="amount" class="form-label">Amount (₦)</label>
                    <input id="amount" name="amount" type="number" min="0.01" step="0.01" required value="{{ old('amount', (float) $t->advance_requested) }}" class="form-input">
                    @error('amount')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="paid_on" class="form-label">Paid on</label>
                    <input id="paid_on" name="paid_on" type="date" required max="{{ today()->toDateString() }}" value="{{ old('paid_on', today()->toDateString()) }}" class="form-input">
                    <label for="reference" class="form-label">Payment voucher or transfer reference</label>
                    <input id="reference" name="reference" required maxlength="60" value="{{ old('reference') }}" class="form-input">
                    @error('reference')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record the advance</button>
                </form>
            @endif

            @if($canRetire)
                <form method="POST" action="{{ route('travel.retire', $t) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Report and retire</p>
                    <label for="report" class="form-label">Report of the trip</label>
                    <textarea id="report" name="report" rows="5" required maxlength="20000" class="form-input" placeholder="What was done, what was agreed, what follows">{{ old('report') }}</textarea>
                    @error('report')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="returned_on" class="form-label">Back on</label>
                    <input id="returned_on" name="returned_on" type="date" required min="{{ $t->departs_on->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ old('returned_on', min($t->returns_on, today())->toDateString()) }}" class="form-input">
                    @error('returned_on')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="actual_fare" class="form-label">Fare spent (₦)</label><input id="actual_fare" name="actual_fare" type="number" min="0" step="0.01" value="{{ old('actual_fare', (float) $t->fare) }}" class="form-input"></div>
                        <div><label for="actual_other" class="form-label">Other spent (₦)</label><input id="actual_other" name="actual_other" type="number" min="0" step="0.01" value="{{ old('actual_other', (float) $t->other_costs) }}" class="form-input"></div>
                    </div>
                    <p class="text-xs text-gray-500">The allowance is worked out from the nights away at {{ $n($t->rate) }} a night{{ $t->day_share !== null ? '; back the same day, '.rtrim(rtrim(number_format((float) $t->day_share, 2), '0'), '.').'% of it' : '' }}.</p>
                    <label for="attachments" class="form-label">Receipts (tickets, hotel bills)</label>
                    <input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">
                    @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Send to Finance &amp; Accounts</button>
                </form>
            @endif

            @if($canSettle)
                <form method="POST" action="{{ route('travel.settle', $t) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Accept the retirement</p>
                    <p>{{ ucfirst($balanceText) }}.</p>
                    @if((float) $t->balance != 0)
                        <label for="settled_reference" class="form-label">{{ (float) $t->balance > 0 ? 'Refund receipt number' : 'Reimbursement voucher reference' }}</label>
                        <input id="settled_reference" name="settled_reference" required maxlength="60" value="{{ old('settled_reference') }}" class="form-input">
                        @error('settled_reference')<p class="form-error">{{ $message }}</p>@enderror
                        <label for="settled_on" class="form-label">On</label>
                        <input id="settled_on" name="settled_on" type="date" max="{{ today()->toDateString() }}" value="{{ old('settled_on', today()->toDateString()) }}" class="form-input">
                    @endif
                    <input name="note" maxlength="1000" placeholder="Note (optional)" aria-label="Note" class="form-input">
                    <button class="btn-primary btn-sm">Accept and close</button>
                </form>
                <form method="POST" action="{{ route('travel.query', $t) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Return it for correction</p>
                    <textarea name="reason" rows="2" required maxlength="1000" placeholder="What is missing or wrong" aria-label="Reason" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Return to {{ $t->traveller->name }}</button>
                </form>
            @endif

            @if($canCancel)
                <form method="POST" action="{{ route('travel.cancel', $t) }}" class="card card-body space-y-2 text-sm" onsubmit="return confirm('Cancel this request?')">@csrf
                    <p class="font-semibold">Cancel the request</p>
                    <input name="reason" required maxlength="1000" placeholder="Why" aria-label="Reason" class="form-input">
                    <button class="btn-secondary btn-sm">Cancel the request</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
