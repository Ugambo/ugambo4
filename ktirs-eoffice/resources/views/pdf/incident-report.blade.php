<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Incident report {{ $incident->number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $incident->number }} · Security incident report · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<h1>SECURITY INCIDENT REPORT</h1>
<table class="kv">
    <tr><td class="k">Reference</td><td>{{ $incident->number }}</td></tr>
    <tr><td class="k">Kind</td><td>{{ $incident->kind->label() }} ({{ mb_strtolower($incident->severity->label()) }})</td></tr>
    <tr><td class="k">When</td><td>{{ $incident->occurred_at->format('l j F Y, H:i') }}</td></tr>
    <tr><td class="k">Where</td><td>{{ $incident->location }}</td></tr>
    <tr><td class="k">Reported by</td><td>{{ $incident->reporter?->name }}, {{ $incident->created_at->format('j M Y, H:i') }}</td></tr>
    <tr><td class="k">Status</td><td>{{ $incident->status->label() }}{{ $incident->assignee ? '; investigated by '.$incident->assignee->name : '' }}</td></tr>
    @if($incident->persons_involved)<tr><td class="k">Persons involved</td><td style="white-space: pre-line">{{ $incident->persons_involved }}</td></tr>@endif
    @if($incident->property_involved)<tr><td class="k">Property involved</td><td style="white-space: pre-line">{{ $incident->property_involved }}</td></tr>@endif
    <tr><td class="k">Police</td><td>{{ $incident->police_informed ? 'Informed'.($incident->police_station ? ', '.$incident->police_station : '').($incident->police_reference ? ', reference '.$incident->police_reference : '') : 'Not informed' }}</td></tr>
</table>
<p><strong>What happened</strong></p>
<div style="white-space: pre-line">{{ $incident->description }}</div>
@if($incident->findings)
<p style="margin-top: 5mm"><strong>Findings</strong></p>
<div style="white-space: pre-line">{{ $incident->findings }}</div>
@endif
@if($incident->action_taken)
<p style="margin-top: 5mm"><strong>Action taken</strong></p>
<div style="white-space: pre-line">{{ $incident->action_taken }}</div>
@endif
@php($notes = $incident->events->where('kind', 'comment'))
@if($notes->isNotEmpty())
<p class="small" style="margin-top: 5mm"><strong>Investigation notes</strong></p>
@foreach($notes as $n)
<p class="small">{{ $n->created_at->format('j M Y, H:i') }}, {{ $n->user?->name }}: {{ $n->body }}</p>
@endforeach
@endif
@if($incident->closed_at)
<p style="margin-top: 12mm">______________________________<br>{{ $incident->closer?->name }}<br><span class="small">Closed {{ $incident->closed_at->format('j F Y') }}</span></p>
@endif
</body>
</html>
