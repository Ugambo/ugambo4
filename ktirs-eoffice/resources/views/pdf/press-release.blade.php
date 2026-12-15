<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Press release {{ $release->number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $release->number }} · Press release{{ $release->status->value === 'withdrawn' ? ' (WITHDRAWN)' : '' }}</div>
@include('pdf.partials.tps-letterhead')
<h1>PRESS RELEASE</h1>
<p style="text-align: center; margin-top: -2mm">
    <strong>{{ $release->embargo_until && $release->embargo_until->isFuture() ? 'EMBARGOED UNTIL '.strtoupper($release->embargo_until->format('j F Y, g:i a')) : 'FOR IMMEDIATE RELEASE' }}</strong>
</p>
@if($release->status->value === 'withdrawn')
<p style="text-align: center; color: #b91c1c"><strong>WITHDRAWN on {{ $release->withdrawn_at?->format('j F Y') }}</strong></p>
@endif
<table class="kv">
    <tr><td class="k">Reference</td><td>{{ $release->number }}</td></tr>
    <tr><td class="k">Date</td><td>{{ ($release->issued_at ?? now())->format('j F Y') }}</td></tr>
</table>
<h2 style="text-align: center">{{ strtoupper($release->title) }}</h2>
<div class="body">{!! $release->body !!}</div>
<p style="text-align: center; margin-top: 6mm">- ENDS -</p>
<p style="margin-top: 12mm">______________________________<br>
    {{ $release->signer?->name ?? $release->drafter?->name }}<br>
    <span class="small">{{ $release->signer?->designation ?: 'Head, Public Relations' }}<br>For: {{ $org['name'] }}</span></p>
<p class="small" style="margin-top: 8mm"><strong>For enquiries:</strong> Public Relations Unit, {{ $org['short'] }}@if($org['phone']) · {{ $org['phone'] }}@endif @if($org['email'])· {{ $org['email'] }}@endif</p>
</body>
</html>
