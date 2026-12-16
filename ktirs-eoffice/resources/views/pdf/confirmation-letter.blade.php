<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $c->number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
@php $s = $c->staff; $for = $approverTitle === 'the Executive Chairman' ? 'Executive Chairman, '.$org['name'] : null; @endphp
<div class="foot">{{ $org['short'] }} · {{ $c->number }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<table class="kv">
    <tr><td class="k">Reference</td><td>{{ $c->number }}</td></tr>
    <tr><td class="k">Date</td><td>{{ ($c->decided_at ?? now())->format('j F Y') }}</td></tr>
    <tr><td class="k">To</td><td>{{ trim(($s?->title ? $s->title.' ' : '').$s?->displayName()) }}@if($s?->file_number) ({{ $s->file_number }})@endif<br>{{ $s?->designation }}@if($s?->directorate) · {{ $s->directorate->name }}@endif</td></tr>
</table>
@if($c->decision === 'confirm')
    <h1>CONFIRMATION OF APPOINTMENT</h1>
    <p>Following the satisfactory completion of your probation, I am pleased to inform you that {{ $approverTitle }} has approved the confirmation of your appointment with the Service with effect from <strong>{{ $c->effective_on->format('j F Y') }}</strong>.</p>
    <p>Your appointment, first made on {{ $c->appointed_on->format('j F Y') }}, is now permanent and pensionable, subject to the Public Service Rules and the conditions of service of the Service.</p>
    <p>Please accept my congratulations. I trust that you will continue to give your best to the Service.</p>
@elseif($c->decision === 'extend')
    <h1>EXTENSION OF PROBATION</h1>
    <p>Your appointment, first made on {{ $c->appointed_on->format('j F Y') }}, has been reviewed at the end of your probation. {{ ucfirst($approverTitle) }} has directed that your probation be extended by <strong>{{ $c->extend_months }} months</strong>, with effect from {{ $c->effective_on->format('j F Y') }}, for the following reasons:</p>
    <p style="margin-left: 8mm">{!! nl2br(e($c->decision_note)) !!}</p>
    <p>Your confirmation will be considered again at the end of the extended period, on {{ $c->effective_on->copy()->addMonthsNoOverflow((int) $c->extend_months)->format('j F Y') }}. You are advised to work on the points above with your head of department or unit.</p>
@else
    <h1>APPOINTMENT NOT CONFIRMED</h1>
    <p>Your appointment, first made on {{ $c->appointed_on->format('j F Y') }}, has been reviewed at the end of your probation. I regret to inform you that {{ $approverTitle }} has not approved the confirmation of your appointment, for the following reasons:</p>
    <p style="margin-left: 8mm">{!! nl2br(e($c->decision_note)) !!}</p>
    <p>Human Capital Management will write to you on the next steps.</p>
@endif
<p style="margin-top: 14mm">______________________________<br>{{ $signer?->name }}<br><span class="small">{{ $signer?->designation ?: 'Director, Human Capital Management' }}@if($for)<br>for: {{ $for }}@endif</span></p>
<p class="small" style="margin-top: 6mm">Copy: Personal file · Head of department or unit{{ $c->decision === 'confirm' ? ' · Finance & Accounts (payroll)' : '' }}</p>
</body>
</html>
