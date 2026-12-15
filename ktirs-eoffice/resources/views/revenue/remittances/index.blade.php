@php $n = fn ($a) => '₦'.number_format((float) $a, 2); $gap = round($figures['collected'] - $figures['remitted'], 2); @endphp
<x-app-layout title="State account">
    <x-slot name="header">Payments into the State account</x-slot>
    @include('revenue.partials.nav')

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div><label for="month" class="form-label">Month collected</label><input id="month" name="month" type="month" value="{{ $monthKey }}" max="{{ today()->format('Y-m') }}" class="form-input" data-autosubmit></div>
        <noscript><button class="btn-secondary">Show</button></noscript>
        <p class="pb-2 text-sm text-gray-600">Due in the State account by <strong>{{ $due->format('j F Y') }}</strong>, with the certified schedule.</p>
    </form>

    @if($officer && $overdue)
        <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
            <p class="font-semibold">Past the due day</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach($overdue as $o)
                    <li><a href="{{ route('revenue.remittances.index', ['month' => sprintf('%04d-%02d', $o['year'], $o['month'])]) }}" class="underline">{{ $o['label'] }}</a>:
                        collected {{ $n($o['collected']) }}, paid in {{ $n($o['remitted']) }} · {{ $o['schedule'] ? mb_strtolower($o['schedule']->statusLabel()) : 'no schedule yet' }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card card-body"><p class="text-xs text-gray-500">Collected (accepted returns)</p><p class="text-lg font-semibold tabular-nums">{{ $n($figures['collected']) }}</p>
            <p class="text-xs text-gray-500">{{ $figures['accepted'] }} of {{ $figures['offices'] }} office returns accepted</p></div>
        <div class="card card-body"><p class="text-xs text-gray-500">Paid into the State account</p><p class="text-lg font-semibold tabular-nums">{{ $n($figures['remitted']) }}</p>
            <p class="text-xs text-gray-500">{{ $remittances->count() }} payment(s)</p></div>
        <div class="card card-body"><p class="text-xs text-gray-500">{{ $gap >= 0 ? 'Not yet paid in' : 'Paid in above the collections' }}</p>
            <p @class(['text-lg font-semibold tabular-nums', 'text-red-700' => $gap > 0.004 && today()->isAfter($due)])>{{ $n(abs($gap)) }}</p></div>
        <div class="card card-body"><p class="text-xs text-gray-500">Schedule</p>
            @if($schedule)
                <p><span class="badge {{ $schedule->badgeClasses() }}">{{ $schedule->statusLabel() }}</span></p><p class="font-mono text-xs text-gray-500">{{ $schedule->reference }}</p>
            @else
                <p class="text-sm text-gray-600">Not prepared</p>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3 [&>*]:min-w-0">
        <div class="space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">By revenue head, {{ $month->format('F Y') }}</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Revenue head</th><th class="text-right">Collected</th><th class="text-right">Paid in</th><th class="text-right">Difference</th></tr></thead>
                    <tbody>
                    @forelse($figures['heads'] as $h)
                        <tr><td>{{ $h['name'] }}</td><td class="text-right tabular-nums">{{ $n($h['collected']) }}</td><td class="text-right tabular-nums">{{ $n($h['remitted']) }}</td>
                            <td class="text-right tabular-nums">{{ $n($h['collected'] - $h['remitted']) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-gray-500">Nothing collected or paid in for this month yet.</td></tr>
                    @endforelse
                    </tbody>
                    @if($figures['heads'])
                        <tfoot><tr class="font-semibold"><td>Total</td><td class="text-right tabular-nums">{{ $n($figures['collected']) }}</td><td class="text-right tabular-nums">{{ $n($figures['remitted']) }}</td><td class="text-right tabular-nums">{{ $n($gap) }}</td></tr></tfoot>
                    @endif
                </table></div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Payments for {{ $month->format('F Y') }}</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Paid</th><th>Bank · reference</th><th>For</th><th class="text-right">Amount</th><th></th></tr></thead>
                    <tbody>
                    @forelse($remittances as $r)
                        <tr>
                            <td class="whitespace-nowrap">{{ $r->paid_on->format('j M Y') }}<div class="font-mono text-xs text-gray-500">{{ $r->reference }}</div></td>
                            <td>{{ $r->bank }}{{ $r->account ? ' · '.$r->account : '' }}<div class="break-all font-mono text-xs text-gray-500">{{ $r->transaction_reference }}</div></td>
                            <td>{{ $r->sourceLabel() }}@if($r->note)<div class="text-xs text-gray-500">{{ $r->note }}</div>@endif</td>
                            <td class="text-right tabular-nums">{{ $n($r->amount) }}</td>
                            <td class="text-right">
                                @if($officer && ! $schedule?->isLocked())
                                    <form method="POST" action="{{ route('revenue.remittances.destroy', $r) }}" data-confirm="Remove payment {{ $r->reference }}?">@csrf @method('DELETE')
                                        <button class="text-xs text-red-700 hover:underline">Remove</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-500">No payment recorded for this month.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                @error('remittance')<p class="form-error px-4 pb-3">{{ $message }}</p>@enderror
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Recent schedules</h2></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($schedules as $s)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                            <a href="{{ route('revenue.remittances.index', ['month' => sprintf('%04d-%02d', $s->year, $s->month)]) }}" class="text-brand-700 hover:underline">{{ $s->periodLabel() }}</a>
                            <span class="tabular-nums text-gray-600">{{ $n($s->collected) }} collected · {{ $n($s->remitted) }} paid in</span>
                            <span class="badge {{ $s->badgeClasses() }}">{{ $s->statusLabel() }}</span>
                        </li>
                    @empty
                        <li class="px-4 py-6 text-center text-gray-500">No schedule yet.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <aside class="order-first space-y-4 lg:order-none">
            @if($schedule)
                <section class="card card-body space-y-2 text-sm">
                    <p class="font-semibold">Schedule {{ $schedule->reference }}</p>
                    <dl class="space-y-1 text-gray-700">
                        <div>Prepared by {{ $schedule->preparer?->name ?? '—' }}, {{ $schedule->updated_at->format('j M Y') }}</div>
                        @if($schedule->certified_at)<div>Certified by {{ $schedule->certifier?->name }}, {{ $schedule->certified_at->format('j M Y') }}</div>@endif
                        @if($schedule->sent_on)<div>Sent to the Accountant-General {{ $schedule->sent_on->format('j M Y') }}</div>@endif
                        @if($schedule->acknowledged_on)<div>Acknowledged {{ $schedule->acknowledged_on->format('j M Y') }}{{ $schedule->acknowledgment_reference ? ' (ref. '.$schedule->acknowledgment_reference.')' : '' }}</div>@endif
                        @if($schedule->remarks)<div class="whitespace-pre-line text-gray-600">{{ $schedule->remarks }}</div>@endif
                    </dl>
                    @if($schedule->status !== 'draft')
                        <a href="{{ route('revenue.remittances.pdf', $schedule) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Schedule (PDF)</a>
                    @endif
                    @error('status')<p class="form-error">{{ $message }}</p>@enderror
                </section>
                @if($certifies && $schedule->status === 'draft')
                    <form method="POST" action="{{ route('revenue.remittances.certify', $schedule) }}" class="card card-body space-y-2 text-sm"
                          data-confirm="Certify the schedule for {{ $schedule->periodLabel() }}? The month closes to new payments.">@csrf
                        <p class="font-semibold">Certify</p>
                        <p class="text-gray-600">The figures are taken as they stand when you certify.</p>
                        <button class="btn-primary btn-sm">Certify the schedule</button>
                    </form>
                @endif
                @if($certifies && $schedule->status === 'certified')
                    <form method="POST" action="{{ route('revenue.remittances.reopen', $schedule) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Correct it before it is sent</p>
                        <input name="reason" maxlength="500" required placeholder="What needs correcting" aria-label="Reason" class="form-input">
                        @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Open again</button>
                    </form>
                @endif
                @if($officer && $schedule->status === 'certified')
                    <form method="POST" action="{{ route('revenue.remittances.sent', $schedule) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Sent to the Accountant-General</p>
                        <input name="sent_on" type="date" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" aria-label="Date sent" class="form-input">
                        @error('sent_on')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Record as sent</button>
                    </form>
                @endif
                @if($officer && $schedule->status === 'sent')
                    <form method="POST" action="{{ route('revenue.remittances.acknowledged', $schedule) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Acknowledgment</p>
                        <input name="acknowledged_on" type="date" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" aria-label="Date acknowledged" class="form-input">
                        @error('acknowledged_on')<p class="form-error">{{ $message }}</p>@enderror
                        <input name="acknowledgment_reference" maxlength="100" placeholder="Their reference (optional)" aria-label="Their reference" class="form-input">
                        <button class="btn-secondary btn-sm">Record the acknowledgment</button>
                    </form>
                @endif
            @endif

            @if($officer && ! $schedule?->isLocked() && $month->isBefore(today()->startOfMonth()))
                <form method="POST" action="{{ route('revenue.remittances.prepare') }}" class="card card-body space-y-2 text-sm">@csrf
                    <input type="hidden" name="month" value="{{ $monthKey }}">
                    <p class="font-semibold">{{ $schedule ? 'Bring the schedule up to date' : 'Prepare the schedule' }}</p>
                    <p class="text-gray-600">{{ $certifier?->name ?? 'The Director of Revenue Accounting' }} certifies it.</p>
                    <textarea name="remarks" rows="2" maxlength="2000" placeholder="Remarks, e.g. why some is not yet paid in" aria-label="Remarks" class="form-input">{{ old('remarks', $schedule?->remarks) }}</textarea>
                    @error('month')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">{{ $schedule ? 'Update' : 'Prepare' }}</button>
                </form>
            @endif

            @if($officer && ! $schedule?->isLocked())
                <form method="POST" action="{{ route('revenue.remittances.store') }}" class="card card-body space-y-2 text-sm">@csrf
                    <input type="hidden" name="month" value="{{ $monthKey }}">
                    <p class="font-semibold">Record a payment for {{ $month->format('F Y') }}</p>
                    <div><label for="paid_on" class="form-label">Date paid</label><input id="paid_on" name="paid_on" type="date" required max="{{ today()->toDateString() }}" value="{{ old('paid_on', today()->toDateString()) }}" class="form-input">
                        @error('paid_on')<p class="form-error">{{ $message }}</p>@enderror</div>
                    <div><label for="bank" class="form-label">Bank</label><input id="bank" name="bank" required maxlength="100" value="{{ old('bank') }}" class="form-input"></div>
                    <div><label for="account" class="form-label">State account (name or number)</label><input id="account" name="account" maxlength="150" value="{{ old('account') }}" placeholder="e.g. Consolidated Revenue Fund" class="form-input"></div>
                    <div><label for="transaction_reference" class="form-label">Bank reference / teller</label><input id="transaction_reference" name="transaction_reference" required maxlength="100" value="{{ old('transaction_reference') }}" class="form-input">
                        @error('transaction_reference')<p class="form-error">{{ $message }}</p>@enderror</div>
                    <div><label for="amount" class="form-label">Amount (₦)</label><input id="amount" name="amount" type="number" step="0.01" min="0.01" required value="{{ old('amount') }}" class="form-input">
                        @error('amount')<p class="form-error">{{ $message }}</p>@enderror</div>
                    <div><label for="tax_head_id" class="form-label">Revenue head</label>
                        <select id="tax_head_id" name="tax_head_id" class="form-input"><option value="">All heads / several</option>@foreach($heads as $id => $name)<option value="{{ $id }}" @selected((int) old('tax_head_id') === $id)>{{ $name }}</option>@endforeach</select></div>
                    <div><label for="source" class="form-label">Or source (optional)</label><input id="source" name="source" maxlength="150" value="{{ old('source') }}" placeholder="e.g. Road taxes, all offices" class="form-input"></div>
                    <div><label for="note" class="form-label">Note (optional)</label><input id="note" name="note" maxlength="2000" value="{{ old('note') }}" class="form-input"></div>
                    <button class="btn-primary btn-sm">Record the payment</button>
                </form>
            @elseif($schedule?->isLocked())
                <p class="text-sm text-gray-600">The schedule for {{ $month->format('F Y') }} is certified: payments for the month are closed.</p>
            @endif
        </aside>
    </div>
</x-app-layout>
