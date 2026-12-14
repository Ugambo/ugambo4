<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $c->letter_number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
@php $s = $c->staff; $e = $c->exercise; @endphp
<div class="foot">{{ $org['short'] }} · {{ $c->letter_number }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<table class="kv">
    <tr><td class="k">Reference</td><td>{{ $c->letter_number }}</td></tr>
    <tr><td class="k">Date</td><td>{{ ($c->promoted_at ?? now())->format('j F Y') }}</td></tr>
    <tr><td class="k">To</td><td>{{ trim(($s?->title ? $s->title.' ' : '').$s?->displayName()) }}@if($s?->file_number) ({{ $s->file_number }})@endif<br>{{ $c->directorate?->name ?? $s?->directorate?->name }}</td></tr>
</table>
<h1>LETTER OF PROMOTION</h1>
<p>I am pleased to inform you that the Executive Chairman has approved your promotion as follows, with effect from <strong>{{ $e->effective_on->format('j F Y') }}</strong>:</p>
<table class="kv">
    <tr><td class="k">From</td><td>{{ \App\Models\PromotionCandidate::gradeLabel($c->from_grade) }}{{ $c->from_step ? ', step '.$c->from_step : '' }}{{ $c->from_designation ? ' · '.$c->from_designation : '' }}</td></tr>
    <tr><td class="k">To</td><td><strong>{{ \App\Models\PromotionCandidate::gradeLabel($c->to_grade) }}, step 1{{ ($c->to_designation ?: $c->from_designation) ? ' · '.($c->to_designation ?: $c->from_designation) : '' }}</strong></td></tr>
</table>
<p>The promotion is based on your performance, as shown in your annual appraisals{{ $c->exam_score !== null ? ', and on your result in the promotion examination' : '' }}. Your salary and allowances will be adjusted accordingly.</p>
<p>Please accept my congratulations. I trust that you will continue to give your best to the Service.</p>
<p style="margin-top: 14mm">______________________________<br>{{ $signer?->name }}<br><span class="small">{{ $signer?->designation ?: 'Director, Human Capital Management' }}<br>for: Executive Chairman, {{ $org['name'] }}</span></p>
<p class="small" style="margin-top: 6mm">Copy: Personal file · Finance & Accounts (payroll)</p>
</body>
</html>
