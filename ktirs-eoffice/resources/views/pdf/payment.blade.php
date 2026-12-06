@php $n = fn ($a) => '₦'.number_format((float) $a, 2); $v = $payment->voucher; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $payment->number }}</title>
<style>
    @page { margin: 14mm 14mm 16mm 14mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #111; line-height: 1.35; }
    .head { text-align: center; border-bottom: 1.5pt solid #14532d; padding-bottom: 3mm; margin-bottom: 4mm; }
    .head img { height: 16mm; }
    .org { font-size: 12pt; font-weight: bold; color: #14532d; }
    h1 { font-size: 12pt; margin: 2mm 0 0; letter-spacing: 0.5pt; }
    table { border-collapse: collapse; width: 100%; }
    .meta td { padding: 1mm 2mm 1mm 0; vertical-align: top; }
    .meta td.k { color: #555; width: 34mm; }
    .lines td { padding: 1.5mm; border-bottom: 0.4pt solid #ccc; }
    .lines tr.total td { font-weight: bold; border-top: 1pt solid #333; border-bottom: none; }
    .r { text-align: right; }
    .void { border: 1.5pt solid #b91c1c; color: #b91c1c; padding: 2mm; margin-bottom: 4mm; font-weight: bold; }
    .sign { margin-top: 14mm; }
    .sign td { width: 50%; padding-right: 10mm; vertical-align: bottom; }
    .line { border-top: 0.6pt solid #333; padding-top: 1mm; font-size: 8pt; color: #444; }
    .foot { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #666; text-align: center; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} e-Office · {{ $payment->number }} · printed {{ now()->format('j M Y, H:i') }}</div>
<div class="head">
    @if($logo)<img src="{{ $logo }}" alt=""><br>@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    <h1>PAYMENT RECORD</h1>
    <div>Finance &amp; Accounts · <strong>{{ $payment->number }}</strong></div>
</div>

@if($payment->isReversed())
    <div class="void">REVERSED on {{ $payment->reversed_at->format('j F Y') }} by {{ $payment->reverser?->name }}: {{ $payment->reversal_reason }}</div>
@endif

<table class="meta">
    <tr><td class="k">Payment voucher</td><td>{{ $v->reference }}<br>{{ $v->subject }}</td><td class="k">Approved</td><td>{{ $v->approved_at?->format('j F Y') }}<br>{{ $v->finalApprover?->name }}</td></tr>
    <tr><td class="k">Department</td><td>{{ $v->directorate?->name ?? '—' }}</td><td class="k">Budget line</td><td>{{ $payment->line?->label() ?? '—' }}</td></tr>
    <tr><td class="k">Payee</td><td>{{ $payment->payee_name }}</td><td class="k">Bank / account</td><td>{{ $payment->payee_bank ?? '—' }} {{ $payment->payee_account }}</td></tr>
    <tr><td class="k">Paid on</td><td>{{ $payment->paid_on->format('j F Y') }}</td><td class="k">Method</td><td>{{ $payment->method->label() }}</td></tr>
    <tr><td class="k">{{ $payment->method->referenceLabel() }}</td><td>{{ $payment->transaction_reference ?? '—' }}</td><td class="k">Paid from</td><td>{{ $payment->source_account ?? '—' }}</td></tr>
</table>

<table class="lines" style="margin-top: 5mm">
    <tr><td>Amount paid (gross)</td><td class="r">{{ $n($payment->gross_amount) }}</td></tr>
    @foreach(['wht' => 'Withholding tax', 'vat' => 'VAT', 'stamp_duty' => 'Stamp duty', 'other_deductions' => 'Other deductions'] as $k => $label)
        @if((float) $payment->$k > 0)<tr><td>less {{ $label }}</td><td class="r">({{ $n($payment->$k) }})</td></tr>@endif
    @endforeach
    <tr class="total"><td>Net paid to the payee</td><td class="r">{{ $n($payment->net_amount) }}</td></tr>
</table>
<p style="margin-top: 3mm">Voucher amount {{ $n($v->total_amount) }} · status: {{ $v->pay_status?->label() }}.</p>
@if($payment->note)<p><strong>Note:</strong> {{ $payment->note }}</p>@endif

<table class="sign">
    <tr>
        <td><div style="min-height: 8mm">{{ $payment->recorder?->name }}<br><span style="color:#555">{{ $payment->created_at->format('j M Y') }}</span></div><div class="line">Recorded by (Finance &amp; Accounts)</div></td>
        <td><div style="min-height: 8mm">&nbsp;</div><div class="line">Checked by</div></td>
    </tr>
</table>
</body>
</html>
