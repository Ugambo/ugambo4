<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Audit report {{ $engagement->number }}</title>
@include('pdf.partials.tps-head')
<style>
    table.finding { border-collapse: collapse; width: 100%; margin: 2.5mm 0 3.5mm; border: 0.6pt solid #bbb; }
    table.finding td { padding: 1.2mm 2.5mm; vertical-align: top; }
    table.finding td.h { background: #f3f4f6; font-weight: bold; }
    table.finding td.k { width: 26%; color: #555; font-size: 8pt; }
    .lbl { font-size: 8pt; color: #555; font-weight: bold; margin: 3mm 0 1mm; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $engagement->number }} · Internal audit report · Confidential · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<h1>INTERNAL AUDIT REPORT</h1>
<table class="kv">
    <tr><td class="k">Reference</td><td>{{ $engagement->number }}</td></tr>
    <tr><td class="k">Audit</td><td><strong>{{ $engagement->title }}</strong> ({{ mb_strtolower($engagement->kind->label()) }})</td></tr>
    <tr><td class="k">Unit audited</td><td>{{ $engagement->directorate?->name }}@if($engagement->directorate?->head)<br><span class="small">Head: {{ $engagement->directorate->head->name }}</span>@endif</td></tr>
    <tr><td class="k">Period of fieldwork</td><td>{{ $engagement->started_at?->format('j M Y') ?? '—' }} to {{ $engagement->reported_at?->format('j M Y') }}</td></tr>
    <tr><td class="k">Lead auditor</td><td>{{ $engagement->lead?->name ?? '—' }}@php $members = $engagement->team()->where('id', '!=', $engagement->lead_id); @endphp @if($members->isNotEmpty())<br><span class="small">With {{ $members->pluck('name')->join(', ') }}</span>@endif</td></tr>
    @if($engagement->programme)<tr><td class="k">Programme</td><td>{{ $engagement->programme->title }} ({{ $engagement->programme->year }})</td></tr>@endif
</table>
<div class="lbl">OBJECTIVES</div>
<div style="white-space: pre-line">{{ $engagement->objectives }}</div>
<div class="lbl">SUMMARY</div>
<div style="white-space: pre-line">{{ $engagement->report_summary }}</div>
<div class="lbl">FINDINGS ({{ $engagement->findings->count() }})</div>
@forelse($engagement->findings->sortBy(fn ($f) => $f->risk->sortOrder()) as $f)
    <table class="finding">
        <tr><td class="h" colspan="2">{{ $f->number }}: {{ $f->title }}</td></tr>
        <tr><td class="k">Risk · status</td><td><strong>{{ $f->risk->label() }}</strong> · {{ $f->status->label() }}@if($f->amount_involved) · Amount involved: ₦{{ number_format((float) $f->amount_involved, 2) }}@endif</td></tr>
        <tr><td class="k">Observation</td><td style="white-space: pre-line">{{ $f->observation }}</td></tr>
        <tr><td class="k">Recommendation</td><td style="white-space: pre-line">{{ $f->recommendation }}</td></tr>
        @if($f->management_response)
            <tr><td class="k">Management response</td><td style="white-space: pre-line">{{ $f->management_response }}</td></tr>
            <tr><td class="k">Action agreed</td><td>{{ $f->agreed_action }}<br><span class="small">Owner: {{ $f->owner?->name }} · Target: {{ $f->target_on?->format('j M Y') }}</span></td></tr>
        @endif
    </table>
@empty
    <p>No findings were raised.</p>
@endforelse
<p style="margin-top: 12mm">______________________________<br>{{ $engagement->lead?->name }}<br><span class="small">For: Head, Internal Audit</span></p>
</body>
</html>
