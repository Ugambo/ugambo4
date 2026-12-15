<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Attendance register {{ $month->format('F Y') }}</title>
<style>
    @page { margin: 10mm 8mm 12mm 8mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 7pt; color: #111; }
    .letterhead { text-align: center; border-bottom: 1.5pt solid #14532d; padding-bottom: 2mm; margin-bottom: 3mm; }
    .letterhead img { height: 13mm; }
    .org { font-size: 11pt; font-weight: bold; color: #14532d; margin-top: 1mm; }
    .small { font-size: 7pt; color: #444; }
    h1 { font-size: 10.5pt; margin: 0 0 2mm; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 0.3pt solid #9ca3af; padding: 0.8mm 0.4mm; text-align: center; }
    th { background: #14532d; color: #fff; font-size: 6.5pt; }
    th.off, td.off { background: #e5e7eb; }
    td.name { text-align: left; white-space: nowrap; padding-left: 1mm; font-size: 6.8pt; }
    td.a { color: #b91c1c; font-weight: bold; }
    td.l { color: #92400e; font-weight: bold; }
    td.sum { font-weight: bold; background: #f3f4f6; }
    tr { page-break-inside: avoid; }
    .foot { margin-top: 3mm; font-size: 6.5pt; color: #555; }
</style>
</head>
<body>
@include('pdf.partials.ktirs-head', ['logo' => $logo, 'band' => null])
<h1>Attendance register: {{ $month->format('F Y') }} · {{ $directorate?->name ?? 'All departments' }}</h1>
<p class="small">Working hours {{ $hours }}.</p>
<table>
    <thead>
        <tr>
            <th style="text-align:left">Officer</th>
            @foreach($days as $d)<th @class(['off' => ! $workingDays[$d->day]])>{{ $d->day }}</th>@endforeach
            <th>P</th><th>L</th><th>A</th><th>LV</th><th>OD</th>
        </tr>
    </thead>
    <tbody>
    @foreach($staff as $s)
        @php $row = $grid->get($s->id); $sum = $summary[$s->id]; @endphp
        <tr>
            <td class="name">{{ $s->formalName() }} <span class="small">{{ $s->directorate?->abbreviation }}</span></td>
            @foreach($days as $d)
                @php $code = $row?->get($d->day)?->status?->code(); @endphp
                <td @class(['off' => ! $workingDays[$d->day] && ! $code, 'a' => $code === 'A', 'l' => $code === 'L'])>{{ $code }}</td>
            @endforeach
            @foreach(['present', 'late', 'absent', 'on_leave', 'outside'] as $k)<td class="sum">{{ $sum[$k] }}</td>@endforeach
        </tr>
    @endforeach
    </tbody>
</table>
<p class="foot">
    @foreach(\App\Enums\AttendanceStatus::cases() as $st){{ $st->code() }} {{ $st->label() }}@if(! $loop->last) · @endif @endforeach. Shaded: weekends and public holidays.
    Printed from the KTIRS e-Office on {{ now()->format('j M Y, H:i') }} by {{ $printedBy->name }}.
</p>
</body>
</html>
