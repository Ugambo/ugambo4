<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Case brief {{ $case->number }}</title>
@include('pdf.partials.tps-head')
<style>
    .marking { text-align: center; font-weight: bold; letter-spacing: 2pt; font-size: 9pt; color: #a8323f; border: 1pt solid #a8323f; padding: 1mm; margin-bottom: 3mm; }
    table.list { width: 100%; border-collapse: collapse; font-size: 8.5pt; margin-bottom: 4mm; }
    table.list th, table.list td { border: 0.5pt solid #999; padding: 1mm 1.5mm; text-align: left; vertical-align: top; }
    table.list th { background: #eee; }
    h2 { font-size: 10.5pt; margin: 5mm 0 2mm; }
</style>
</head>
<body>
<div class="foot">{{ mb_strtoupper($case->classification->label()) }} · {{ $case->number }} · printed by {{ $printedBy->name }}, {{ now()->format('j M Y, H:i') }} · do not copy or pass on</div>
<div class="marking">{{ mb_strtoupper($case->classification->label()) }}</div>
@include('pdf.partials.tps-letterhead')
<h1>CASE BRIEF</h1>
<table class="kv">
    <tr><td class="k">Case</td><td>{{ $case->number }}: {{ $case->title }}</td></tr>
    <tr><td class="k">Kind</td><td>{{ $kinds[$case->kind] ?? $case->kind }}; risk {{ strtolower($risks[$case->risk] ?? $case->risk) }}</td></tr>
    <tr><td class="k">About</td><td>{{ $case->subjectLine() }}</td></tr>
    <tr><td class="k">Status</td><td>{{ $case->status->label() }}{{ $case->outcome ? ': '.$case->outcome->label() : '' }}</td></tr>
    <tr><td class="k">Lead officer</td><td>{{ $case->lead?->name ?? '–' }}</td></tr>
    <tr><td class="k">Opened</td><td>{{ $case->created_at->format('j F Y') }} by {{ $case->opener->name }}</td></tr>
    @if($case->target_on && $case->status->isLive())<tr><td class="k">Target date</td><td>{{ $case->target_on->format('j F Y') }}</td></tr>@endif
</table>
<p><strong>Summary</strong></p>
<div style="white-space: pre-line">{{ $case->summary }}</div>

@if($case->evidence->isNotEmpty())
<h2>Evidence</h2>
<table class="list"><tr><th>No.</th><th>Item</th><th>Collected</th><th>Held by</th><th>Status</th></tr>
@foreach($case->evidence as $ev)<tr><td style="white-space: nowrap">{{ $ev->number }}</td><td>{{ $ev->title }} ({{ $evidenceKinds[$ev->kind] ?? $ev->kind }})</td><td>{{ $ev->collected_on->format('j M Y') }}</td><td>{{ $ev->holderName() }}</td><td>{{ $ev->statusLabel() }}</td></tr>@endforeach
</table>
@endif

@if($case->reports->isNotEmpty())
<h2>Field reports</h2>
@foreach($case->reports as $r)
<p class="small"><strong>{{ $r->number }} {{ $r->title }}</strong>, {{ $r->report_on->format('j M Y') }}, {{ $r->author->name }} ({{ strtolower(\App\Models\IntelReport::STATUSES[$r->status]) }})</p>
<div class="small" style="white-space: pre-line">{{ $r->observations }}</div>
@endforeach
@endif

@if($case->findings->isNotEmpty())
<h2>Findings</h2>
<table class="list"><tr><th>Finding</th><th>Seriousness</th><th>Decision</th></tr>
@foreach($case->findings as $f)<tr><td><strong>{{ $f->title }}</strong><br>{{ $f->description }}@if($f->recommendation)<br><em>Recommendation:</em> {{ $f->recommendation }}@endif</td><td>{{ \App\Models\IntelFinding::SEVERITIES[$f->severity] ?? $f->severity }}</td><td>{{ \App\Models\IntelFinding::STATUSES[$f->status] }}</td></tr>@endforeach
</table>
@endif

@if($case->escalations->isNotEmpty())
<h2>Escalations</h2>
<table class="list"><tr><th>To</th><th>Date</th><th>Status</th></tr>
@foreach($case->escalations as $e)<tr><td>{{ $e->toName() }}{{ $e->reference ? ', ref. '.$e->reference : '' }}</td><td>{{ $e->created_at->format('j M Y') }}</td><td>{{ \App\Models\IntelEscalation::STATUSES[$e->status] }}</td></tr>@endforeach
</table>
@endif

@if($case->closed_at)
<h2>Outcome</h2>
<div style="white-space: pre-line">{{ $case->outcome?->label() }}. {{ $case->outcome_note }}</div>
<p style="margin-top: 10mm">______________________________<br>{{ $case->closer?->name }}<br><span class="small">Closed {{ $case->closed_at->format('j F Y') }}</span></p>
@endif
</body>
</html>
