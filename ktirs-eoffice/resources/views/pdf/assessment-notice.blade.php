@php $n = fn ($v) => '₦'.number_format((float) $v, 2); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Notice of assessment {{ $a->number }}</title>
<style>
    @page { margin: 14mm 18mm 18mm 18mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #111; line-height: 1.45; }
    .head { text-align: center; border-bottom: 1.5pt solid #14532d; padding-bottom: 3mm; margin-bottom: 5mm; }
    .head img { height: 16mm; }
    .org { font-size: 12.5pt; font-weight: bold; color: #14532d; }
    .contact { font-size: 8pt; color: #444; }
    h1 { font-size: 12pt; text-align: center; margin: 2mm 0 4mm; letter-spacing: 0.5pt; }
    table.meta { width: 100%; margin-bottom: 4mm; }
    table.meta td { vertical-align: top; }
    table.t { border-collapse: collapse; width: 100%; margin: 2mm 0 4mm; }
    table.t th { background: #14532d; color: #fff; text-align: left; padding: 1.8mm; font-size: 8.5pt; }
    table.t td { padding: 1.8mm; border-bottom: 0.4pt solid #ccc; }
    table.t td.r, table.t th.r { text-align: right; }
    .due { border: 1pt solid #14532d; padding: 3mm; margin: 3mm 0; }
    .small { font-size: 8pt; color: #444; }
    .sign { margin-top: 12mm; }
    .foot { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7pt; color: #666; text-align: center; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $a->number }} · printed {{ now()->format('j M Y, H:i') }}</div>
<div class="head">
    @if($logo)<img src="{{ $logo }}" alt=""><br>@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    <div class="contact">{{ $org['address'] }}@if($org['phone']) · {{ $org['phone'] }}@endif @if($org['email']) · {{ $org['email'] }}@endif</div>
</div>
<h1>NOTICE OF ASSESSMENT{{ $a->supersedes ? ' (REVISED)' : '' }}</h1>
<table class="meta"><tr>
    <td><strong>{{ $a->taxpayer->name }}</strong><br>
        @if($a->taxpayer->address){!! nl2br(e($a->taxpayer->address)) !!}<br>@endif
        @if($a->taxpayer->tin)TIN: {{ $a->taxpayer->tin }}@endif</td>
    <td style="text-align:right">Assessment no.: <strong>{{ $a->number }}</strong><br>Date of issue: {{ $a->issued_on?->format('j F Y') }}<br>Tax office: {{ $a->office->name }}</td>
</tr></table>

<table class="t">
    <thead><tr><th>Tax</th><th>Kind</th><th>Year / period</th>@if($a->income !== null)<th class="r">Income assessed</th>@endif<th class="r">Tax payable</th></tr></thead>
    <tbody><tr>
        <td>{{ $a->taxHead->name }}</td><td>{{ $a->kind->label() }}</td><td>{{ $a->periodLabel() }}</td>
        @if($a->income !== null)<td class="r">{{ $n($a->income) }}</td>@endif
        <td class="r"><strong>{{ $n($a->amount) }}</strong></td>
    </tr></tbody>
</table>
@if($a->basis)<p><strong>Basis of assessment:</strong> {!! nl2br(e($a->basis)) !!}</p>@endif
@if($a->supersedes)<p>This assessment replaces assessment {{ $a->supersedes->number }} of {{ $a->supersedes->issued_on?->format('j F Y') }}. Payments made against it are credited to this assessment.</p>@endif

<div class="due">
    <strong>Amount payable: {{ $n($a->amount) }}</strong>, by <strong>{{ $a->due_on?->format('j F Y') }}</strong>.<br>
    Pay through any of the collecting banks or the State's payment platform, quoting assessment number <strong>{{ $a->number }}</strong>{{ $a->taxpayer->tin ? ' and your TIN' : '' }}. Keep your receipt.
</div>
<p>If you disagree with this assessment, you may object in writing to the {{ $org['short'] }}, giving your grounds, within {{ $objectionDays }} days of the date of this notice. Tax not in dispute remains payable by the date above. Tax unpaid after that date attracts interest and penalties as provided by law.</p>

<div class="sign">
    <p style="margin-top: 10mm"><strong>{{ $signatory['name'] ?: '________________________' }}</strong><br>{{ $signatory['title'] }}<br>for: Executive Chairman</p>
</div>
<p class="small">Issued by {{ $a->issuer?->name }}. Check that a notice is genuine at any {{ $org['short'] }} office.</p>
</body>
</html>
