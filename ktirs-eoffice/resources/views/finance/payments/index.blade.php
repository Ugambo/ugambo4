@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Payments">
    <x-slot name="header">Payments</x-slot>
    @include('finance.partials.nav')

    @php $withAudit = \App\Models\VoucherAuditCheck::whereIn('status', ['pending', 'queried'])->count(); @endphp
    @if($withAudit)
        <p class="mb-4 rounded-md border border-gold-200 bg-gold-50 p-3 text-sm text-gold-900">{{ $withAudit }} approved voucher(s) are with Internal Audit for the check before payment. They appear here once passed.</p>
    @endif

    <section class="card mb-6">
        <div class="card-header"><h3 class="font-semibold">Approved vouchers waiting for payment</h3>
            <span class="text-sm text-gray-500">{{ $queue->count() }} voucher(s) · {{ $n($queue->sum(fn ($v) => (float) $v->total_amount - (float) $v->paid_sum)) }} still to pay</span></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Voucher</th><th>Approved</th><th>Payee</th><th>Department / line</th><th class="text-right">Amount</th><th class="text-right">Still to pay</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($queue as $v)
                    <tr>
                        <td><a href="{{ route('documents.show', $v) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $v->reference }}</a><div class="text-xs text-gray-500">{{ \Illuminate\Support\Str::limit($v->subject, 60) }}</div></td>
                        <td class="whitespace-nowrap">{{ $v->approved_at?->format('j M Y') }}<div class="text-xs text-gray-500">{{ (int) $v->approved_at?->startOfDay()->diffInDays(today()) }} day(s)</div></td>
                        <td>{{ $v->meta['payee_name'] ?? '—' }}</td>
                        <td>{{ $v->directorate?->abbreviation ?? '—' }}<div class="text-xs text-gray-500">{{ $v->budgetLine?->code ?? ($v->meta['budget_head'] ?? '—') }}</div></td>
                        <td class="text-right">{{ $n($v->total_amount) }}</td>
                        <td class="text-right font-medium">{{ $n((float) $v->total_amount - (float) $v->paid_sum) }}</td>
                        <td><span class="badge {{ $v->pay_status->badgeClasses() }}">{{ $v->pay_status->label() }}</span></td>
                        <td class="text-right">@if($canRecord && $v->created_by !== auth()->id())<a href="{{ route('finance.payments.create', $v) }}" class="btn-primary btn-sm">Record payment</a>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-6 text-center text-gray-500">No approved voucher is waiting for payment.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h3 class="font-semibold">Payments register</h3></div>
        <form method="GET" class="grid grid-cols-2 gap-3 border-b border-gray-100 p-4 lg:grid-cols-6">
            <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Payment, voucher, payee or reference" class="form-input"></div>
            <div><label for="method" class="form-label">Method</label><select id="method" name="method" class="form-input"><option value="">All</option>@foreach($methods as $v => $l)<option value="{{ $v }}" @selected(($filters['method'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="form-input"></div>
            <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="form-input"></div>
            <div class="flex items-end gap-2"><label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="reversed" value="1" @checked($filters['reversed'] ?? false) class="rounded border-gray-300"> Reversed too</label></div>
            <div class="col-span-2 lg:col-span-6"><button class="btn-secondary">Show</button></div>
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Payment</th><th>Paid on</th><th>Voucher</th><th>Payee</th><th>Method / reference</th><th class="text-right">Gross</th><th class="text-right">Net paid</th></tr></thead>
                <tbody>
                @forelse($payments as $p)
                    <tr @class(['text-gray-400 line-through' => $p->isReversed()])>
                        <td><a href="{{ route('finance.payments.show', $p) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $p->number }}</a></td>
                        <td class="whitespace-nowrap">{{ $p->paid_on->format('j M Y') }}</td>
                        <td class="font-mono text-xs">{{ $p->voucher->reference }}</td>
                        <td>{{ $p->payee_name }}</td>
                        <td>{{ $p->method->label() }}<div class="text-xs text-gray-500">{{ $p->transaction_reference }}</div></td>
                        <td class="text-right">{{ $n($p->gross_amount) }}</td>
                        <td class="text-right font-medium">{{ $n($p->net_amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-6 text-center text-gray-500">No payments match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3">{{ $payments->links() }}</div>
    </section>
</x-app-layout>
