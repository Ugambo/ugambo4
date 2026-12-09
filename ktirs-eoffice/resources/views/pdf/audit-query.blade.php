<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Audit query {{ $query->number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $query->number }} · Internal audit query · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<h1>AUDIT QUERY</h1>
<table class="kv">
    <tr><td class="k">Reference</td><td>{{ $query->number }}</td></tr>
    <tr><td class="k">To</td><td>{{ $query->addressee?->name }}@if($query->addressee?->designation), {{ $query->addressee->designation }}@endif<br>{{ $query->directorate?->name }}</td></tr>
    <tr><td class="k">From</td><td>{{ $query->raiser?->name }}<br>Internal Audit</td></tr>
    <tr><td class="k">Date</td><td>{{ $query->created_at->format('j F Y') }}</td></tr>
    <tr><td class="k">Reply due</td><td><strong>{{ $query->due_on?->format('j F Y') }}</strong></td></tr>
    @if($query->engagement)<tr><td class="k">Audit</td><td>{{ $query->engagement->number }}: {{ $query->engagement->title }}</td></tr>@endif
    @if($query->voucher)<tr><td class="k">Payment voucher</td><td>{{ $query->voucher->reference }}: {{ $query->voucher->subject }}</td></tr>@endif
    <tr><td class="k">Subject</td><td><strong>{{ $query->subject }}</strong></td></tr>
</table>
<div style="white-space: pre-line">{{ $query->details }}</div>
<p>Please reply in writing, with any supporting documents, on or before the date above.</p>
@if($query->reply)
<p class="small" style="margin-top: 6mm"><strong>Reply</strong> ({{ $query->replier?->name }}, {{ $query->replied_at?->format('j M Y') }})</p>
<div class="small" style="white-space: pre-line">{{ $query->reply }}</div>
@endif
<p style="margin-top: 14mm">______________________________<br>{{ $query->raiser?->name }}<br><span class="small">Internal Audit</span></p>
</body>
</html>
