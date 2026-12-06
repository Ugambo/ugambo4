@php $n = fn ($a) => '₦'.number_format((float) $a, 2); $v = $payment->voucher; @endphp
<x-app-layout :title="$payment->number">
    <x-slot name="header">Payment {{ $payment->number }}</x-slot>
    @include('finance.partials.nav')

    @if($payment->isReversed())
        <div class="mb-4 rounded-md border-2 border-red-300 bg-red-50 p-4 text-sm text-red-900"><strong>Reversed</strong> on {{ $payment->reversed_at->format('j M Y, H:i') }} by {{ $payment->reverser?->name }}: {{ $payment->reversal_reason }}</div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <div class="card-header"><h3 class="font-mono font-semibold">{{ $payment->number }}</h3><a href="{{ route('finance.payments.pdf', $payment) }}" class="btn-secondary btn-sm">Print (PDF)</a></div>
            <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">Voucher</dt><dd><a href="{{ route('documents.show', $v) }}" class="font-mono text-brand-700 hover:underline">{{ $v->reference }}</a><div>{{ $v->subject }}</div></dd></div>
                <div><dt class="text-gray-500">Payee</dt><dd class="font-medium">{{ $payment->payee_name }}</dd><dd class="text-gray-600">{{ $payment->payee_bank }} <span class="font-mono">{{ $payment->payee_account }}</span></dd></div>
                <div><dt class="text-gray-500">Paid on · method</dt><dd>{{ $payment->paid_on->format('j F Y') }} · {{ $payment->method->label() }}</dd></div>
                <div><dt class="text-gray-500">{{ $payment->method->referenceLabel() }}</dt><dd class="font-mono">{{ $payment->transaction_reference ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Paid from</dt><dd>{{ $payment->source_account ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Budget line</dt><dd>@if($payment->line)<a href="{{ route('finance.budget.show', $payment->line) }}" class="text-brand-700 hover:underline">{{ $payment->line->label() }}</a>@else — @endif</dd></div>
                <div><dt class="text-gray-500">Department</dt><dd>{{ $v->directorate?->name ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Recorded by</dt><dd>{{ $payment->recorder?->name }} · {{ $payment->created_at->format('j M Y, H:i') }}</dd></div>
                @if($payment->note)<div class="sm:col-span-2"><dt class="text-gray-500">Note</dt><dd>{{ $payment->note }}</dd></div>@endif
            </dl>
            <table class="table text-sm">
                <tbody>
                <tr><td>Amount paid (gross)</td><td class="text-right font-medium">{{ $n($payment->gross_amount) }}</td></tr>
                @foreach(['wht' => 'Withholding tax', 'vat' => 'VAT', 'stamp_duty' => 'Stamp duty', 'other_deductions' => 'Other deductions'] as $k => $label)
                    @if((float) $payment->$k > 0)<tr><td class="pl-8 text-gray-600">less {{ $label }}</td><td class="text-right text-gray-600">({{ $n($payment->$k) }})</td></tr>@endif
                @endforeach
                <tr class="font-semibold"><td>Net paid to the payee</td><td class="text-right">{{ $n($payment->net_amount) }}</td></tr>
                </tbody>
            </table>
            @if($payment->attachments->isNotEmpty())
                <div class="border-t border-gray-100 px-4 py-3 text-sm"><p class="mb-1 text-gray-500">Attachments</p>
                    <ul>@foreach($payment->attachments as $a)<li><a href="{{ route('finance.payments.attachment', [$payment, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a></li>@endforeach</ul></div>
            @endif
        </section>

        <aside class="min-w-0 space-y-4">
            <section class="card card-body text-sm">
                <p class="text-gray-500">The voucher</p>
                <p class="mt-1"><span class="badge {{ $v->pay_status?->badgeClasses() }}">{{ $v->pay_status?->label() }}</span></p>
                <p class="mt-2">Amount {{ $n($v->total_amount) }} · still to pay <strong>{{ $n($outstanding) }}</strong></p>
            </section>
            @if($canReverse)
                <form method="POST" action="{{ route('finance.payments.reverse', $payment) }}" class="card card-body space-y-2 text-sm">
                    @csrf
                    <label for="reason" class="form-label">Reverse this payment</label>
                    <textarea id="reason" name="reason" rows="2" required maxlength="500" class="form-input" placeholder="Why: recorded in error, transfer failed and was returned…"></textarea>
                    <button class="btn-danger btn-sm" onclick="return confirm('Reverse this payment? The voucher will wait for payment again.')">Reverse</button>
                </form>
            @endif
            @if($canClose)
                <form method="POST" action="{{ route('finance.payments.close', $v) }}" class="card card-body space-y-2 text-sm">
                    @csrf
                    <label for="close_reason" class="form-label">Close the voucher for payment</label>
                    <textarea id="close_reason" name="reason" rows="2" required maxlength="500" class="form-input" placeholder="Why nothing more will be paid"></textarea>
                    <button class="btn-secondary btn-sm">Close for payment</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
