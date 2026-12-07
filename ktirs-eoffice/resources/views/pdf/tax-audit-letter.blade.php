<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $letters[0]['subject'] ?? 'Letter' }}</title>
<style>
    @page { margin: 14mm 18mm 18mm 18mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #111; line-height: 1.45; }
    .head { text-align: center; border-bottom: 1.5pt solid #14532d; padding-bottom: 3mm; margin-bottom: 5mm; }
    .head img { height: 16mm; }
    .org { font-size: 12.5pt; font-weight: bold; color: #14532d; }
    .contact { font-size: 8pt; color: #444; }
    .meta { width: 100%; margin-bottom: 4mm; }
    .meta td { vertical-align: top; }
    .subject { font-weight: bold; text-decoration: underline; margin: 4mm 0; }
    table.t { border-collapse: collapse; width: 100%; margin: 2mm 0 3mm; font-size: 8.5pt; }
    table.t th { background: #14532d; color: #fff; text-align: left; padding: 1.5mm; }
    table.t td { padding: 1.5mm; border-bottom: 0.4pt solid #ccc; }
    table.t tfoot td { font-weight: bold; border-top: 1pt solid #333; }
    table.t .r { text-align: right; white-space: nowrap; }
    table.t th:first-child { width: 30%; }
    table.t.wide { font-size: 7.5pt; }
    .r { text-align: right; }
    .sign { margin-top: 14mm; }
    .foot { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7pt; color: #666; text-align: center; }
    .page { page-break-after: always; }
    .page:last-child { page-break-after: auto; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} · Tax Audit &amp; Compliance · printed {{ now()->format('j M Y, H:i') }}</div>
@foreach($letters as $l)
    <div class="page">
        <div class="head">
            @if($logo)<img src="{{ $logo }}" alt=""><br>@endif
            <div class="org">{{ strtoupper($org['name']) }}</div>
            <div class="contact">{{ $org['address'] }}@if($org['phone']) · {{ $org['phone'] }}@endif @if($org['email']) · {{ $org['email'] }}@endif</div>
        </div>
        <table class="meta"><tr><td>Ref: <strong>{{ $l['reference'] }}</strong></td><td style="text-align:right">{{ $l['date']?->format('j F Y') }}</td></tr></table>
        <div>
            <strong>{{ $l['to']['name'] }}</strong><br>
            @if($l['to']['address']){!! nl2br(e($l['to']['address'])) !!}<br>@endif
            @if($l['to']['tin'])TIN: {{ $l['to']['tin'] }}@endif
        </div>
        <p class="subject">{{ $l['subject'] }}</p>
        @foreach($l['paragraphs'] as $p)<p>{{ $p }}</p>@endforeach
        @if($l['table'])
            <table @class(['t', 'wide' => count($l['table']['columns']) > 5])>
                <thead><tr>@foreach($l['table']['columns'] as $i => $c)<th @class(['r' => $i > 0 && count($l['table']['columns']) > 2])>{{ $c }}</th>@endforeach</tr></thead>
                <tbody>@foreach($l['table']['rows'] as $row)<tr>@foreach($row as $i => $cell)<td @class(['r' => $i > 0 && count($row) > 2])>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody>
                @if($l['table']['foot'])<tfoot><tr>@foreach($l['table']['foot'] as $i => $cell)<td @class(['r' => $i > 0 && count($l['table']['foot']) > 2])>{{ $cell }}</td>@endforeach</tr></tfoot>@endif
            </table>
        @endif
        @foreach($l['closing'] as $p)<p>{{ $p }}</p>@endforeach
        <div class="sign">
            <p>Yours faithfully,</p>
            <p style="margin-top: 12mm"><strong>{{ $signatory['name'] ?: '________________________' }}</strong><br>{{ $signatory['title'] }}<br>for: Executive Chairman</p>
        </div>
    </div>
@endforeach
</body>
</html>
