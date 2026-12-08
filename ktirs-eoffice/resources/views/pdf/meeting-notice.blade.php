<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Notice of meeting {{ $meeting->number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $meeting->number }} · Confidential · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<h1>NOTICE OF MEETING</h1>
<table class="kv">
    <tr><td class="k">Reference</td><td>{{ $meeting->number }}</td></tr>
    <tr><td class="k">Meeting</td><td><strong>{{ $meeting->title }}</strong><br>{{ $meeting->committee->name }}</td></tr>
    <tr><td class="k">Date and time</td><td>{{ $meeting->starts_at->format('l j F Y, H:i') }}</td></tr>
    <tr><td class="k">Venue</td><td>{{ $meeting->venue }}</td></tr>
    <tr><td class="k">Chair</td><td>{{ $meeting->committee->chair->name }}@if($meeting->committee->chair->designation), {{ $meeting->committee->chair->designation }}@endif</td></tr>
</table>
<p>You are invited to attend. The agenda is:</p>
<table class="kv">
    @foreach($meeting->items as $i => $item)
        <tr><td style="width: 7%">{{ $i + 1 }}.</td><td><strong>{{ $item->title }}</strong>@if($item->presenter) <span class="small">({{ $item->presenter->name }})</span>@endif
            @if($item->brief)<div class="small" style="white-space: pre-line">{{ $item->brief }}</div>@endif</td></tr>
    @endforeach
</table>
<p class="small">Papers for the items are in the e-Office under the meeting {{ $meeting->number }}. Please send apologies to the secretary if you cannot attend.</p>
<p class="small"><strong>Distribution:</strong> {{ $meeting->attendees->map(fn ($a) => $a->user->name)->implode(', ') }}</p>
<p style="margin-top: 10mm">{{ $meeting->committee->secretary->name }}<br><span class="small">Secretary, {{ $meeting->committee->name }} · {{ ($meeting->notice_sent_at ?? now())->format('j F Y') }}</span></p>
</body>
</html>
