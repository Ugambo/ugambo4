@php $n = fn ($a) => number_format((float) $a, 2); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Schedule {{ $schedule->reference }}</title>
@include('pdf.partials.tps-head')
<style>
    table.grid { width: 100%; border-collapse: collapse; margin: 3mm 0; }
    table.grid th, table.grid td { border: 0.3mm solid #999; padding: 1.2mm 2mm; font-size: 9pt; }
    table.grid th { background: #f1f1f1; text-align: left; }
    table.grid td.num, table.grid th.num { text-align: right; }
    table.grid tfoot td { font-weight: bold; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $schedule->reference }} · Payments into the State account, {{ $schedule->periodLabel() }}</div>
@include('pdf.partials.tps-letterhead')
<table style="width: 100%; margin-bottom: 5mm">
    <tr><td>Ref: {{ $schedule->reference }}</td><td style="text-align: right">{{ ($schedule->certified_at ?? now())->format('j F Y') }}</td></tr>
</table>
<p>{!! nl2br(e($addressee)) !!}</p>
<p>Sir/Madam,</p>
<p style="text-align: center"><strong>SCHEDULE OF REVENUE COLLECTED AND PAID INTO THE STATE ACCOUNT: {{ mb_strtoupper($schedule->periodLabel()) }}</strong></p>
<p>We forward the schedule of revenue collected by the {{ $org['name'] }} in {{ $schedule->periodLabel() }}, as shown in the
    accepted returns of its revenue offices, and of the payments made into the State account for the month.</p>

<table class="grid">
    <thead><tr><th>Revenue head</th><th class="num">Collected (₦)</th><th class="num">Paid in (₦)</th><th class="num">Difference (₦)</th></tr></thead>
    <tbody>
    @foreach($figures['heads'] as $h)
        <tr><td>{{ $h['name'] }}</td><td class="num">{{ $n($h['collected']) }}</td><td class="num">{{ $n($h['remitted']) }}</td><td class="num">{{ $n($h['collected'] - $h['remitted']) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><td>Total</td><td class="num">{{ $n($schedule->collected) }}</td><td class="num">{{ $n($schedule->remitted) }}</td><td class="num">{{ $n($schedule->outstanding()) }}</td></tr></tfoot>
</table>

<p><strong>Payments made</strong></p>
<table class="grid">
    <thead><tr><th>Date</th><th>Bank</th><th>Reference</th><th>For</th><th class="num">Amount (₦)</th></tr></thead>
    <tbody>
    @forelse($remittances as $r)
        <tr><td>{{ $r->paid_on->format('j M Y') }}</td><td>{{ $r->bank }}{{ $r->account ? ', '.$r->account : '' }}</td><td>{{ $r->transaction_reference }}</td><td>{{ $r->sourceLabel() }}</td><td class="num">{{ $n($r->amount) }}</td></tr>
    @empty
        <tr><td colspan="5">None.</td></tr>
    @endforelse
    </tbody>
</table>
@if($schedule->remarks)<p><strong>Remarks:</strong> {!! nl2br(e($schedule->remarks)) !!}</p>@endif
<p>Copies of the bank tellers and credit advices are available on request. Kindly acknowledge receipt, quoting our reference above.</p>
<p style="margin-top: 14mm">______________________________<br>
    {{ $signer?->name }}<br>
    <span class="small">{{ $signer?->designation ?: 'Director, Revenue Accounting' }}<br>For: Executive Chairman, {{ $org['name'] }}</span></p>
</body>
</html>
