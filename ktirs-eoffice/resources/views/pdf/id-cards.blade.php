<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>ID cards</title>
<style>
    @page { margin: {{ $single ? '0' : '12mm 14mm' }}; }
    html, body { margin: 0; padding: 0; }
    body { font-family: "DejaVu Sans", sans-serif; color: #111; }
    /* On card-sized pages a hair under the page, or dompdf's rounding pushes the card onto a second page */
    .card { width: {{ $single ? '85.4mm' : '85.6mm' }}; height: {{ $single ? '53.6mm' : '54mm' }}; position: relative; overflow: hidden; box-sizing: border-box; background: #fff; {{ $single ? '' : 'border: 0.4pt dashed #999;' }} }
    .band { background: #14532d; color: #fff; height: 11mm; padding: 1.2mm 2mm 0; box-sizing: border-box; }
    .band img { height: 8.4mm; float: left; margin-right: 1.6mm; background: #fff; border-radius: 4.2mm; }
    .band .org { font-size: 6.4pt; font-weight: bold; line-height: 1.15; }
    .band .sub { font-size: 5pt; letter-spacing: 0.6pt; color: #fde68a; }
    .photo { position: absolute; left: 2.5mm; top: 13mm; width: 21mm; height: 26mm; border: 0.4pt solid #ccc; }
    .nophoto { position: absolute; left: 2.5mm; top: 13mm; width: 21mm; height: 26mm; border: 0.4pt solid #ccc; font-size: 5pt; color: #999; text-align: center; padding-top: 10mm; box-sizing: border-box; }
    .info { position: absolute; left: 26mm; top: 12.6mm; right: 2mm; font-size: 6pt; line-height: 1.3; }
    .name { font-size: 8pt; font-weight: bold; color: #14532d; margin-bottom: 0.8mm; }
    .k { color: #666; font-size: 4.8pt; text-transform: uppercase; letter-spacing: 0.3pt; }
    .foot { position: absolute; left: 0; right: 0; bottom: 0; height: 5mm; background: #b45309; color: #fff; font-size: 5.4pt; text-align: center; line-height: 5mm; letter-spacing: 0.4pt; }
    .back { font-size: 5.2pt; line-height: 1.3; padding: 3mm 3mm 0; }
    .back .qr { position: absolute; right: 3mm; top: 3mm; width: 22mm; height: 22mm; }
    .back .text { width: 52mm; }
    .back .sign { position: absolute; left: 3mm; bottom: 7mm; font-size: 5.4pt; }
    .back .no { position: absolute; right: 3mm; top: 26mm; width: 22mm; text-align: center; font-size: 5pt; }
    .page-break { page-break-after: always; }
    table.sheet { border-collapse: separate; border-spacing: 4mm; }
    table.sheet td { padding: 0; vertical-align: top; }
</style>
</head>
<body>
@php
    $front = function ($i) use ($org, $logo) { return view('pdf.partials.id-card-front', ['i' => $i, 'org' => $org, 'logo' => $logo])->render(); };
    $back = function ($i) use ($org) { return view('pdf.partials.id-card-back', ['i' => $i, 'org' => $org])->render(); };
@endphp
@if($single)
    @php $i = $items->first(); @endphp
    {!! $front($i) !!}
    <div style="page-break-before: always">{!! $back($i) !!}</div>
@else
    @foreach($items->chunk(8) as $page)
        <p style="font-size: 7pt; color: #666; margin: 0">Fronts · cut along the dashed lines</p>
        <table class="sheet">
            @foreach($page->chunk(2) as $row)
                <tr>@foreach($row as $i)<td>{!! $front($i) !!}</td>@endforeach</tr>
            @endforeach
        </table>
        <div class="page-break"></div>
        <p style="font-size: 7pt; color: #666; margin: 0">Backs · in the same places, for two-sided printing the row is mirrored</p>
        <table class="sheet">
            @foreach($page->chunk(2) as $row)
                <tr>@foreach($row->reverse() as $i)<td>{!! $back($i) !!}</td>@endforeach</tr>
            @endforeach
        </table>
        @if(! $loop->last)<div class="page-break"></div>@endif
    @endforeach
@endif
</body>
</html>
