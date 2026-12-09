<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>TIN notification {{ $reg->tin }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $reg->number }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead', ['band' => \App\Support\Letterhead::bandFor(config('eoffice.taxpayer_service_department', 'TSD'))])
<table style="width:100%; margin-bottom: 4mm"><tr>
    <td><strong>{{ $reg->name }}</strong><br>@if($reg->address){!! nl2br(e($reg->address)) !!}@endif</td>
    <td style="text-align:right">Our ref.: {{ $reg->number }}<br>Date: {{ $reg->issued_on->format('j F Y') }}</td>
</tr></table>
<h1>NOTIFICATION OF TAXPAYER IDENTIFICATION NUMBER</h1>
<p>We are pleased to inform you that you have been registered as a taxpayer with the {{ $org['name'] }}. Your Taxpayer Identification Number (TIN) is:</p>
<div class="box" style="text-align:center"><span class="big">{{ $reg->tin }}</span></div>
<table class="kv">
    <tr><td class="k">Registered name</td><td>{{ $reg->name }}</td></tr>
    <tr><td class="k">Type</td><td>{{ $reg->type->label() }}</td></tr>
    @if($reg->rc_number)<tr><td class="k">Registration number</td><td>{{ $reg->rc_number }}</td></tr>@endif
    <tr><td class="k">Your tax office</td><td>{{ $reg->taxOffice->name }}</td></tr>
</table>
<p>Quote your TIN on every return, payment and letter to the {{ $org['short'] }}. Returns are due as the law provides (employers file their annual return of employees by 31 January). For help, contact the Taxpayer Service desk at any {{ $org['short'] }} office.</p>
<div style="margin-top: 12mm">
    <p><strong>{{ $signatory['name'] ?: '________________________' }}</strong><br>{{ $signatory['title'] }}<br>for: Executive Chairman</p>
</div>
</body>
</html>
