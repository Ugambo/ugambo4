<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Appraisal {{ $a->cycle->year }}</title>
@include('pdf.partials.tps-head')
<style>
    h2 { font-size: 10pt; margin: 5mm 0 1.5mm; color: #14532d; border-bottom: 0.6pt solid #14532d; padding-bottom: 0.8mm; }
    table.scores { border-collapse: collapse; width: 100%; }
    table.scores th, table.scores td { border: 0.4pt solid #bbb; padding: 1.2mm 1.6mm; }
    table.scores th { background: #f0f5f1; text-align: left; font-size: 8.5pt; }
    td.c { text-align: center; width: 9mm; }
    .text { white-space: pre-line; }
</style>
</head>
<body>
@php $s = $a->staff; $score = $a->finalScore(); $rating = $a->finalRating(); @endphp
<div class="foot">{{ $org['short'] }} · Appraisal {{ $a->cycle->year }} · {{ $s?->file_number }} · Confidential · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<p style="text-align: right; margin: 0" class="small"><strong>CONFIDENTIAL</strong></p>
<h1>ANNUAL PERFORMANCE EVALUATION REPORT, {{ $a->cycle->year }}</h1>
<table class="kv">
    <tr><td class="k">Officer</td><td>{{ trim(($s?->title ? $s->title.' ' : '').$s?->formalName()) }}@if($s?->file_number) ({{ $s->file_number }})@endif</td></tr>
    <tr><td class="k">Designation and grade</td><td>{{ $a->designation }} · {{ \App\Models\PromotionCandidate::gradeLabel($a->grade_level) }}</td></tr>
    <tr><td class="k">Department</td><td>{{ $a->directorate?->name ?? $s?->directorate?->name }}{{ $a->department ? ' / '.$a->department->name : '' }}</td></tr>
    <tr><td class="k">Reporting officer</td><td>{{ $a->reportingOfficer?->name }}{{ $a->reportingOfficer?->designation ? ', '.$a->reportingOfficer->designation : '' }}</td></tr>
    <tr><td class="k">Countersigning officer</td><td>{{ $a->countersigningOfficer?->name ?? 'None' }}{{ $a->countersigningOfficer?->designation ? ', '.$a->countersigningOfficer->designation : '' }}</td></tr>
    <tr><td class="k">Status</td><td>{{ $a->status->label() }}</td></tr>
</table>

<h2>Part 1: The officer's self-assessment</h2>
<p class="small">Main duties</p><div class="text">{{ $a->duties ?: '—' }}</div>
<p class="small">Achievements in the year</p><div class="text">{{ $a->achievements ?: '—' }}</div>
@if($a->difficulties)<p class="small">Difficulties met</p><div class="text">{{ $a->difficulties }}</div>@endif
@if($a->training_needs)<p class="small">Training needed</p><div class="text">{{ $a->training_needs }}</div>@endif
<p class="small">Sent {{ $a->submitted_at?->format('j M Y') ?? '—' }}</p>

<h2>Part 2: The reporting officer's assessment</h2>
@if($a->scores)
    <table class="scores">
        <tr><th>Factor</th><th class="c">1</th><th class="c">2</th><th class="c">3</th><th class="c">4</th><th class="c">5</th></tr>
        @foreach($factors as $key => $label)
            <tr><td>{{ $label }}</td>@for($i = 1; $i <= 5; $i++)<td class="c">{{ (int) ($a->scores[$key] ?? 0) === $i ? 'X' : '' }}</td>@endfor</tr>
        @endforeach
    </table>
    <p class="small">1 poor · 2 fair · 3 good · 4 very good · 5 outstanding. Average {{ number_format((float) $a->averageScore(), 2) }}.</p>
    @if($a->strengths)<p class="small">Strengths</p><div class="text">{{ $a->strengths }}</div>@endif
    @if($a->improvements)<p class="small">To improve</p><div class="text">{{ $a->improvements }}</div>@endif
    <p class="small">General comments</p><div class="text">{{ $a->reporting_comments }}</div>
    <p><strong>Promotion:</strong> {{ $a->promotability?->label() }}</p>
    <p class="small">{{ $a->reportingOfficer?->name }}, {{ $a->reviewed_at?->format('j M Y') }}</p>
@else
    <p>Not yet done.</p>
@endif

<h2>Part 3: The countersigning officer</h2>
@if($a->countersigned_at)
    <p>{{ $a->countersign_agrees ? 'Agrees with the reporting officer.' : 'Does not fully agree; overall score changed to '.number_format((float) $a->countersign_score, 2).'.' }}</p>
    @if($a->countersign_comments)<div class="text">{{ $a->countersign_comments }}</div>@endif
    <p class="small">{{ $a->countersigningOfficer?->name }}, {{ $a->countersigned_at->format('j M Y') }}</p>
@else
    <p>{{ $a->countersigning_officer_id ? 'Not yet done.' : 'No countersigning officer.' }}</p>
@endif

@if($score !== null)
    <div class="box"><span class="big">Overall: {{ number_format($score, 2) }} · {{ $rating?->label() }}</span></div>
@endif

<h2>Part 4: The officer</h2>
@if($a->acknowledged_at)
    <p>Seen on {{ $a->acknowledged_at->format('j M Y') }}. {{ $a->officer_agrees ? 'Agrees.' : 'Disagrees.' }}</p>
    @if($a->officer_comments)<div class="text">{{ $a->officer_comments }}</div>@endif
@elseif($a->status->value === 'completed')
    <p>Completed as seen: not signed within the time allowed.</p>
@else
    <p>Not yet seen.</p>
@endif
@if($a->hr_note)
    <h2>HR</h2>
    <div class="text">{{ $a->hr_note }}</div>
    <p class="small">{{ $a->completer?->name }}, {{ $a->completed_at?->format('j M Y') }}</p>
@endif
<p class="small" style="margin-top: 6mm">Copy: Personal file</p>
</body>
</html>
