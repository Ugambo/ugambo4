<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Internal audit programme {{ $programme->year }}</title>
@include('pdf.partials.tps-head')
<style>
    table.grid { border-collapse: collapse; width: 100%; margin-top: 3mm; }
    table.grid th, table.grid td { border: 0.5pt solid #999; padding: 1.4mm 1.6mm; vertical-align: top; font-size: 8.5pt; }
    table.grid th { background: #ecfdf5; text-align: left; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} · Internal audit programme {{ $programme->year }} · {{ $programme->status->label() }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<h1>INTERNAL AUDIT PROGRAMME, {{ $programme->year }}</h1>
<p style="text-align: center"><strong>{{ $programme->title }}</strong></p>
@if($programme->notes)<p style="white-space: pre-line">{{ $programme->notes }}</p>@endif
<table class="grid">
    <thead><tr><th style="width: 5%">#</th><th style="width: 11%">When</th><th style="width: 24%">Unit</th><th>Audit and objectives</th><th style="width: 16%">Lead auditor</th></tr></thead>
    <tbody>
    @forelse($programme->engagements->sortBy(fn ($e) => [$e->quarter ?? 9, $e->starts_on?->timestamp ?? 0]) as $e)
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td>{{ $e->periodLabel() }}</td>
            <td>{{ $e->directorate?->name }}</td>
            <td><strong>{{ $e->title }}</strong> <span class="small">({{ $e->kind->label() }})</span><br><span class="small" style="white-space: pre-line">{{ $e->objectives }}</span></td>
            <td>{{ $e->lead?->name ?? '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="5">No audits planned yet.</td></tr>
    @endforelse
    </tbody>
</table>
@if($programme->approved_at)
<p style="margin-top: 10mm">Approved by {{ $programme->approver?->name }}, Executive Chairman, on {{ $programme->approved_at->format('j F Y') }}.</p>
@else
<p style="margin-top: 14mm">______________________________<br>Executive Chairman<br><span class="small">Approval</span></p>
@endif
</body>
</html>
