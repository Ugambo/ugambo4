<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Annual plan {{ $plan->year }}</title>
@include('pdf.partials.tps-head')
<style>
    table.grid { border-collapse: collapse; width: 100%; font-size: 8pt; }
    table.grid th, table.grid td { border: 0.4pt solid #bbb; padding: 1.2mm 1.5mm; vertical-align: top; text-align: left; }
    table.grid th { background: #f0f4f0; }
    tr.unit td { background: #e6efe8; font-weight: bold; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} · Annual plan {{ $plan->year }} · {{ $plan->status->label() }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<h1>{{ strtoupper($plan->title) }}</h1>
<p style="text-align: center; margin-top: -2mm" class="small">
    {{ $plan->isApproved() ? 'Approved by the Executive Chairman on '.$plan->decided_at?->format('j F Y') : strtoupper($plan->status->label()) }}</p>
@if($plan->summary)<p>{!! nl2br(e($plan->summary)) !!}</p>@endif
<table class="grid">
    <thead><tr><th style="width: 20%">Objective</th><th style="width: 26%">Activity</th><th>Indicator</th><th>Target</th><th>When</th><th style="text-align: right">Budget (₦)</th><th>Status</th><th style="text-align: right">Progress</th></tr></thead>
    <tbody>
    @foreach($plan->activities->groupBy('directorate_id') as $list)
        <tr class="unit"><td colspan="8">{{ $list->first()->directorate?->name }}</td></tr>
        @foreach($list as $a)
            <tr><td>{{ $a->objective }}</td><td>{{ $a->title }}</td><td>{{ $a->indicator }}</td><td>{{ $a->target }}</td><td>{{ $a->quarters() }}</td>
                <td style="text-align: right">{{ $a->budget !== null ? number_format((float) $a->budget, 2) : '' }}</td><td>{{ $a->status->label() }}</td><td style="text-align: right">{{ $a->progress }}%</td></tr>
        @endforeach
    @endforeach
    </tbody>
    <tfoot><tr><td colspan="5"><strong>{{ $plan->activities->count() }} activities</strong></td><td style="text-align: right"><strong>{{ number_format((float) $plan->activities->sum('budget'), 2) }}</strong></td><td colspan="2"></td></tr></tfoot>
</table>
<p class="small" style="margin-top: 5mm">Prepared by Planning, Research & Statistics ({{ $plan->preparer?->name }}).</p>
</body>
</html>
