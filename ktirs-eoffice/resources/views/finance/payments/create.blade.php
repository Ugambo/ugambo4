@php $n = fn ($a) => '₦'.number_format((float) $a, 2); $meta = (array) $voucher->meta; @endphp
<x-app-layout title="Record payment">
    <x-slot name="header">Record payment: {{ $voucher->reference }}</x-slot>
    @include('finance.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
        <section class="card min-w-0 lg:col-span-2">
            <div class="card-header"><h3 class="font-semibold">The voucher</h3><a href="{{ route('documents.show', $voucher) }}" class="text-sm text-brand-700 hover:underline">Open</a></div>
            <dl class="card-body space-y-2 text-sm">
                <div><dt class="text-gray-500">Subject</dt><dd class="font-medium">{{ $voucher->subject }}</dd></div>
                <div><dt class="text-gray-500">Payee</dt><dd class="font-medium">{{ $meta['payee_name'] ?? '—' }}</dd><dd class="text-gray-600">{{ $meta['payee_bank'] ?? '' }} <span class="font-mono">{{ $meta['payee_account'] ?? '' }}</span></dd></div>
                <div><dt class="text-gray-500">Department · raised by</dt><dd>{{ $voucher->directorate?->name ?? '—' }} · {{ $voucher->creator?->name }}</dd></div>
                <div><dt class="text-gray-500">Approved</dt><dd>{{ $voucher->approved_at?->format('j M Y') }} by {{ $voucher->finalApprover?->name }}</dd></div>
                <div><dt class="text-gray-500">Budget line</dt><dd>{{ $voucher->budgetLine?->label() ?? ($meta['budget_head'] ?? '—') }}</dd></div>
                <div class="grid grid-cols-3 gap-2 border-t border-gray-100 pt-2">
                    <div><dt class="text-gray-500">Amount</dt><dd class="font-semibold">{{ $n($voucher->total_amount) }}</dd></div>
                    <div><dt class="text-gray-500">Paid so far</dt><dd>{{ $n((float) $voucher->total_amount - $outstanding) }}</dd></div>
                    <div><dt class="text-gray-500">Still to pay</dt><dd class="font-semibold text-brand-800">{{ $n($outstanding) }}</dd></div>
                </div>
            </dl>
            @if($check && $check['exceeds'])
                <p class="mx-4 mb-4 rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900"><strong>Over budget.</strong> Only {{ $n($check['available']) }} is left on this line for this voucher. Arrange a supplementary budget or a virement first.</p>
            @endif
            <table class="table text-sm">
                <thead><tr><th>Line</th><th class="text-right">Amount</th></tr></thead>
                <tbody>@foreach($voucher->items as $i)<tr><td>{{ $i->description }}</td><td class="text-right">{{ $n($i->amount) }}</td></tr>@endforeach</tbody>
            </table>
            <details class="border-t border-gray-100 px-4 py-3 text-sm">
                <summary class="cursor-pointer text-gray-600">Nothing more will be paid on this voucher?</summary>
                <form method="POST" action="{{ route('finance.payments.close', $voucher) }}" class="mt-2 space-y-2">
                    @csrf
                    <label for="close_reason" class="form-label">Why it is closed for payment</label>
                    <textarea id="close_reason" name="reason" rows="2" required maxlength="500" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Close for payment</button>
                </form>
            </details>
        </section>

        <form method="POST" action="{{ route('finance.payments.store', $voucher) }}" enctype="multipart/form-data" class="card min-w-0 lg:col-span-3"
              x-data="{ gross: '{{ old('gross_amount', number_format($outstanding, 2, '.', '')) }}', wht: '{{ old('wht') }}', vat: '{{ old('vat') }}', sd: '{{ old('stamp_duty') }}', other: '{{ old('other_deductions') }}',
                        net() { const v = (parseFloat(this.gross) || 0) - (parseFloat(this.wht) || 0) - (parseFloat(this.vat) || 0) - (parseFloat(this.sd) || 0) - (parseFloat(this.other) || 0);
                                return '₦' + v.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
            @csrf
            <div class="card-header"><h3 class="font-semibold">The payment</h3><span class="text-sm text-gray-500">As made through the bank or the treasury system</span></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div><label for="paid_on" class="form-label">Date paid</label><input id="paid_on" name="paid_on" type="date" required value="{{ old('paid_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="form-input"></div>
                <div><label for="method" class="form-label">Method</label><select id="method" name="method" class="form-input">@foreach($methods as $v => $l)<option value="{{ $v }}" @selected(old('method', 'transfer') === $v)>{{ $l }}</option>@endforeach</select></div>
                <div><label for="transaction_reference" class="form-label">Transaction / cheque reference</label><input id="transaction_reference" name="transaction_reference" value="{{ old('transaction_reference') }}" maxlength="100" class="form-input"></div>
                <div><label for="source_account" class="form-label">Paid from (KTIRS account)</label><input id="source_account" name="source_account" value="{{ old('source_account') }}" maxlength="150" placeholder="e.g. Overhead account, Zenith Bank" class="form-input"></div>
                <div class="sm:col-span-2"><label for="gross_amount" class="form-label">Amount paid (before deductions)</label>
                    <input id="gross_amount" name="gross_amount" type="number" step="0.01" min="0.01" max="{{ $outstanding }}" required x-model="gross" class="form-input">
                    <p class="form-help">Up to {{ $n($outstanding) }}. Pay part now and the rest later if needed.</p></div>
                <fieldset class="grid grid-cols-2 gap-3 sm:col-span-2 sm:grid-cols-4">
                    <legend class="form-label mb-1">Deducted at source</legend>
                    <div><label for="wht" class="text-xs text-gray-600">Withholding tax</label><input id="wht" name="wht" type="number" step="0.01" min="0" x-model="wht" class="form-input mt-0"></div>
                    <div><label for="vat" class="text-xs text-gray-600">VAT</label><input id="vat" name="vat" type="number" step="0.01" min="0" x-model="vat" class="form-input mt-0"></div>
                    <div><label for="stamp_duty" class="text-xs text-gray-600">Stamp duty</label><input id="stamp_duty" name="stamp_duty" type="number" step="0.01" min="0" x-model="sd" class="form-input mt-0"></div>
                    <div><label for="other_deductions" class="text-xs text-gray-600">Other</label><input id="other_deductions" name="other_deductions" type="number" step="0.01" min="0" x-model="other" class="form-input mt-0"></div>
                </fieldset>
                <p class="rounded-md bg-brand-50 p-3 text-sm sm:col-span-2">Net paid to {{ $meta['payee_name'] ?? 'the payee' }}: <strong x-text="net()"></strong></p>
                <div class="sm:col-span-2"><label for="note" class="form-label">Note (optional)</label><input id="note" name="note" value="{{ old('note') }}" maxlength="500" class="form-input"></div>
                <div class="sm:col-span-2"><label for="attachments" class="form-label">Payment advice, transfer slip or cheque copy</label><input id="attachments" name="attachments[]" type="file" multiple class="mt-1 block w-full text-sm"></div>
            </div>
            <div class="flex flex-wrap gap-2 border-t border-gray-100 px-4 py-3">
                <button class="btn-primary" onclick="return confirm('Record this payment? It is minuted on the voucher and cannot be deleted, only reversed.')">Record payment</button>
                <a href="{{ route('finance.payments.index') }}" class="btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
