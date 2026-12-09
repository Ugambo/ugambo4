<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Legal advice {{ $advice->number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $advice->number }} · Privileged and confidential: legal advice · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead', ['band' => \App\Support\Letterhead::bandFor(config('eoffice.legal_department', 'LSD'))])
<h1>LEGAL ADVICE</h1>
<p class="small" style="text-align: center">Privileged and confidential. For the use of the Service only; not to be shown to any other party.</p>
<table class="kv">
    <tr><td class="k">Reference</td><td>{{ $advice->number }}</td></tr>
    <tr><td class="k">To</td><td>{{ $advice->requester->name }}@if($advice->requester->designation), {{ $advice->requester->designation }}@endif<br>{{ $advice->unitName() }}</td></tr>
    <tr><td class="k">From</td><td>{{ $advice->answerer?->name }}@if($advice->answerer?->designation), {{ $advice->answerer->designation }}@endif<br>Legal Services</td></tr>
    <tr><td class="k">Date</td><td>{{ $advice->answered_at?->format('j F Y') }}</td></tr>
    <tr><td class="k">Subject</td><td><strong>{{ $advice->subject }}</strong> ({{ mb_strtolower($advice->kind->label()) }})</td></tr>
</table>
<p class="small"><strong>What was asked</strong> ({{ $advice->created_at->format('j M Y') }})</p>
<p class="small" style="white-space: pre-line">{{ $advice->details }}</p>
<p><strong>Advice</strong></p>
<div style="white-space: pre-line">{{ $advice->advice }}</div>
<p style="margin-top: 14mm">______________________________<br>{{ $advice->answerer?->name }}<br><span class="small">Legal Services</span></p>
</body>
</html>
