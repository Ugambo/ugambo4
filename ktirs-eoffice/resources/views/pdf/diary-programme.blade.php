<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Programme {{ $day->format('j M Y') }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $label }} · Confidential · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead', ['band' => \App\Support\Letterhead::band(null, $office)])
<h1>PROGRAMME FOR {{ strtoupper($day->format('l j F Y')) }}</h1>
<p style="text-align: center; margin-top: -2mm">{{ $label }} · {{ $office->name }}</p>
@if($rows->isEmpty())
    <p>Nothing is booked for the day.</p>
@else
    <table class="kv">
        @foreach($rows as $row)
            @php $e = $row['entry']; $m = $row['meeting']; @endphp
            <tr>
                <td style="width: 22%"><strong>
                    @if($e && $e->isAway()) All day
                    @elseif($e && $e->spansDays()) {{ $e->starts_at->isSameDay($day) ? 'From '.$e->starts_at->format('H:i') : 'Until '.$e->ends_at->format('H:i') }}
                    @elseif($e) {{ $e->timeRange() }}
                    @else {{ $m->starts_at->format('H:i') }}
                    @endif
                </strong></td>
                <td>
                    @if($e)
                        <strong>{{ $e->title }}</strong> <span class="small">({{ $e->kindLabel() }})</span>
                        @if($e->with_whom)<br>With: {{ $e->with_whom }}@if($e->contact) · {{ $e->contact }}@endif @endif
                        @if($e->location)<br>Venue: {{ $e->location }}@endif
                        @if($e->attendees->isNotEmpty())<br><span class="small">Also attending: {{ $e->attendees->pluck('name')->implode(', ') }}</span>@endif
                        @if($e->notes)<div class="small" style="white-space: pre-line">{{ $e->notes }}</div>@endif
                    @else
                        <strong>{{ $m->title }}</strong> <span class="small">({{ $m->committee->name }}, {{ $m->number }})</span>
                        <br>Venue: {{ $m->venue }}
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
@endif
<p class="small" style="margin-top: 8mm">Prepared by the office from the e-Office diary. Changes after printing are in the e-Office.</p>
</body>
</html>
