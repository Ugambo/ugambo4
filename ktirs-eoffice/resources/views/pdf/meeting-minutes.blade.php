<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Minutes {{ $meeting->number }}</title>
@include('pdf.partials.tps-head')
<style>
    .draft { position: fixed; top: 110mm; left: 0; right: 0; text-align: center; font-size: 60pt; color: #eee; transform: rotate(-30deg); z-index: -1; }
    h2 { font-size: 10pt; margin: 5mm 0 1mm; color: #14532d; }
    table.actions { border-collapse: collapse; width: 100%; margin: 1mm 0 2mm; }
    table.actions th, table.actions td { border: 0.4pt solid #ccc; padding: 1.2mm 1.6mm; font-size: 8.5pt; text-align: left; vertical-align: top; }
    table.actions th { background: #f1f5f1; }
</style>
</head>
<body>
@php $approved = $meeting->status === \App\Enums\MeetingStatus::Approved; $byAttendance = $meeting->attendees->groupBy(fn ($a) => $a->attendance ?? 'none'); @endphp
@unless($approved)<div class="draft">DRAFT</div>@endunless
<div class="foot">{{ $org['short'] }} · {{ $meeting->number }} · Confidential · {{ $approved ? 'approved '.$meeting->approved_at->format('j M Y') : 'draft, not approved' }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<h1>MINUTES</h1>
<p style="text-align: center"><strong>{{ $meeting->title }}</strong><br>{{ $meeting->committee->name }}<br>held on {{ $meeting->starts_at->format('l j F Y') }} at {{ $meeting->starts_at->format('H:i') }}, {{ $meeting->venue }}</p>
<table class="kv">
    <tr><td class="k">Reference</td><td>{{ $meeting->number }}</td></tr>
    <tr><td class="k">Chaired by</td><td>{{ $meeting->chairman?->name }}</td></tr>
    <tr><td class="k">Present</td><td>{{ ($byAttendance['present'] ?? collect())->map(fn ($a) => $a->user->name.($a->role === 'invited' ? ' (in attendance)' : ''))->implode(', ') ?: '—' }}</td></tr>
    @if(isset($byAttendance['apology']))<tr><td class="k">Absent with apology</td><td>{{ $byAttendance['apology']->map(fn ($a) => $a->user->name)->implode(', ') }}</td></tr>@endif
    @if(isset($byAttendance['absent']))<tr><td class="k">Absent</td><td>{{ $byAttendance['absent']->map(fn ($a) => $a->user->name)->implode(', ') }}</td></tr>@endif
    <tr><td class="k">Secretary</td><td>{{ $meeting->committee->secretary->name }}</td></tr>
</table>
@foreach($meeting->items as $i => $item)
    <h2>{{ $i + 1 }}. {{ $item->title }}</h2>
    @if($item->presenter)<p class="small">Presented by {{ $item->presenter->name }}</p>@endif
    @if($item->minutes)<div style="white-space: pre-line">{{ $item->minutes }}</div>@endif
    @if($item->decision)<p><strong>Decision:</strong> <span style="white-space: pre-line">{{ $item->decision }}</span></p>@endif
    @if($item->actions->isNotEmpty())
        <table class="actions"><tr><th style="width: 60%">Action</th><th>By</th><th>Due</th></tr>
            @foreach($item->actions as $a)<tr><td>{{ $a->description }}</td><td>{{ $a->owner->name }}</td><td>{{ $a->due_on->format('j M Y') }}</td></tr>@endforeach
        </table>
    @endif
@endforeach
@php $loose = $meeting->actions->whereNull('agenda_item_id'); @endphp
@if($loose->isNotEmpty())
    <h2>Other action points</h2>
    <table class="actions"><tr><th style="width: 60%">Action</th><th>By</th><th>Due</th></tr>
        @foreach($loose as $a)<tr><td>{{ $a->description }}</td><td>{{ $a->owner->name }}</td><td>{{ $a->due_on->format('j M Y') }}</td></tr>@endforeach
    </table>
@endif
<table style="width: 100%; margin-top: 14mm"><tr>
    <td style="width: 50%">{{ $meeting->committee->secretary->name }}<br><span class="small">Secretary</span></td>
    <td>@if($approved)Approved: {{ $meeting->approver->name }}<br><span class="small">Chair · {{ $meeting->approved_at->format('j F Y') }}</span>@else<span class="small">Not yet approved by the chair</span>@endif</td>
</tr></table>
</body>
</html>
