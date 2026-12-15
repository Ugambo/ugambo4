<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>ID cards</title>
<style>
    @page { margin: {{ $single ? '0' : '9mm 10mm' }}; }
    html, body { margin: 0; padding: 0; }
    body { font-family: "DejaVu Sans", sans-serif; color: #111; }
@include('pdf.partials.id-card-css')
    /* On a card-sized page a hair under the page, or dompdf's rounding pushes the card onto a second page */
    @if($single) .idc { width: 54mm; height: 85.5mm; } @else .idc { border: 0.4pt dashed #94a3b8; } @endif
    .page-break { page-break-after: always; }
    .note { font-size: 7pt; color: #666; margin: 0 0 1mm; }
    table.sheet { border-collapse: separate; border-spacing: 3.5mm 3mm; margin: 0; }
    table.sheet td { padding: 0; vertical-align: top; }
</style>
</head>
<body>
@php
    $face = fn (string $side, array $i) => view('pdf.partials.id-card-'.$side, ['i' => $i, 'org' => $org, 'logo' => $logo, 'design' => $design])->render();
@endphp
@if($single)
    @php $i = $items->first(); @endphp
    {!! $face('front', $i) !!}
    <div style="page-break-before: always">{!! $face('back', $i) !!}</div>
@else
    @foreach($items->chunk(9) as $page)
        <p class="note">Fronts · cut along the dashed lines</p>
        <table class="sheet">
            @foreach($page->chunk(3) as $row)
                <tr>@foreach($row as $i)<td>{!! $face('front', $i) !!}</td>@endforeach @for($n = count($row); $n < 3; $n++)<td style="width: 54mm"></td>@endfor</tr>
            @endforeach
        </table>
        <div class="page-break"></div>
        <p class="note">Backs · in the same places; for two-sided printing each row is mirrored</p>
        <table class="sheet">
            @foreach($page->chunk(3) as $row)
                <tr>@for($n = count($row); $n < 3; $n++)<td style="width: 54mm"></td>@endfor @foreach($row->reverse() as $i)<td>{!! $face('back', $i) !!}</td>@endforeach</tr>
            @endforeach
        </table>
        @if(! $loop->last)<div class="page-break"></div>@endif
    @endforeach
@endif
</body>
</html>
