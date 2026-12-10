<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $case->number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
@php
    $staff = $case->staff;
    $heading = ['query' => 'QUERY', 'decision' => 'DISCIPLINARY DECISION', 'appeal' => 'DECISION ON APPEAL'][$kind];
    $signer = ['query' => $case->issuer, 'decision' => $case->decider, 'appeal' => $case->appealDecider][$kind];
    $date = ['query' => $case->created_at, 'decision' => $case->decided_at, 'appeal' => $case->appeal_decided_at][$kind] ?? now();
@endphp
<div class="foot">{{ $org['short'] }} · {{ $case->number }} · Confidential · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<p style="text-align: right; margin: 0" class="small"><strong>CONFIDENTIAL</strong></p>
<h1>{{ $heading }}</h1>
<table class="kv">
    <tr><td class="k">Reference</td><td>{{ $case->number }}</td></tr>
    <tr><td class="k">To</td><td>{{ trim(($staff?->title ? $staff->title.' ' : '').$staff?->displayName()) }}@if($staff?->file_number) ({{ $staff->file_number }})@endif<br>{{ $staff?->designation }}@if($staff?->designation && $case->directorate), @endif{{ $case->directorate?->name }}</td></tr>
    <tr><td class="k">Date</td><td>{{ $date->format('j F Y') }}</td></tr>
    <tr><td class="k">Subject</td><td><strong>{{ $case->subject }}</strong></td></tr>
    @if($kind === 'query')<tr><td class="k">Reply by</td><td><strong>{{ $case->reply_due_on->format('j F Y') }}</strong></td></tr>@endif
</table>

@if($kind === 'query')
    <p>It has been reported that:</p>
    <div style="white-space: pre-line">{{ $case->allegation }}</div>
    <p>This is {{ mb_strtolower($case->category->label()) }}, contrary to the rules of the Service. You are required to explain in writing, on or before the date above, why disciplinary action should not be taken against you.</p>
    @if($case->reply)
        <p class="small" style="margin-top: 6mm"><strong>Reply received</strong> {{ $case->replied_at?->format('j M Y') }}</p>
        <div class="small" style="white-space: pre-line">{{ $case->reply }}</div>
    @endif
    @if($case->status->value === 'closed' && ! $case->penalty)
        <p class="small"><strong>Outcome:</strong> reply accepted; no further action. {{ $case->consideration }}</p>
    @endif
@elseif($kind === 'decision')
    <p>Further to the query of {{ $case->created_at->format('j F Y') }} on the above subject{{ $case->replied_at ? ', your reply of '.$case->replied_at->format('j F Y') : '' }}{{ $case->hearing_on ? ' and the hearing before the disciplinary panel on '.$case->hearing_on->format('j F Y') : '' }}, the decision is:</p>
    <p style="font-size: 11pt"><strong>{{ $case->penalty?->label() }}</strong></p>
    <div style="white-space: pre-line">{{ $case->decision }}</div>
    @if($case->appeal_due_on)
        <p>If you are not satisfied with this decision, you may appeal in writing to the Executive Chairman on or before {{ $case->appeal_due_on->format('j F Y') }}.</p>
    @endif
@else
    <p>Your appeal of {{ $case->appealed_at?->format('j F Y') }} against the decision of {{ $case->decided_at?->format('j F Y') }} ({{ $case->penalty?->label() }}) has been considered. The decision on appeal is:</p>
    <p style="font-size: 11pt"><strong>{{ \App\Models\DisciplinaryCase::APPEAL_OUTCOMES[$case->appeal_outcome] ?? '' }}{{ $case->appeal_penalty ? ': '.$case->appeal_penalty->label() : '' }}</strong></p>
    <div style="white-space: pre-line">{{ $case->appeal_decision }}</div>
    <p>This decision is final.</p>
@endif

<p style="margin-top: 14mm">______________________________<br>{{ $signer?->name }}<br><span class="small">{{ $signer?->designation ?: ($kind === 'appeal' ? 'Executive Chairman' : '') }}, {{ $org['name'] }}</span></p>
<p class="small" style="margin-top: 6mm">Copy: Personal file</p>
</body>
</html>
