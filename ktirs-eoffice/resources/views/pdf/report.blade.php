<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $result['title'] }}</title>
<style>
    @page { margin: 12mm 12mm 14mm 12mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 8pt; color: #111; line-height: 1.3; }
    .head { border-bottom: 1.5pt solid #14532d; padding-bottom: 2mm; margin-bottom: 3mm; }
    .head img { height: 12mm; float: left; margin-right: 3mm; }
    .org { font-size: 10.5pt; font-weight: bold; color: #14532d; }
    h1 { font-size: 12pt; margin: 1mm 0 0; }
    .sub { color: #444; }
    h2 { font-size: 9.5pt; margin: 5mm 0 1.5mm; color: #14532d; }
    table { border-collapse: collapse; width: 100%; }
    th { background: #14532d; color: #fff; text-align: left; padding: 1.2mm 1.5mm; font-size: 7.5pt; }
    td { padding: 1mm 1.5mm; border-bottom: 0.3pt solid #d1d5db; vertical-align: top; }
    .r { text-align: right; }
    tfoot td { font-weight: bold; border-top: 0.8pt solid #333; }
    .note { color: #555; font-size: 7pt; margin-top: 1mm; }
    .foot { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 7pt; color: #666; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} e-Office · printed {{ now()->format('j M Y, H:i') }} by {{ $printedBy->name }} · internal use only</div>
<div class="head">
    @if($logo)<img src="{{ $logo }}" alt="">@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    <h1>{{ $result['title'] }}</h1>
    <div class="sub">{{ $subtitle }}</div>
    <div style="clear: both;"></div>
</div>

@foreach($result['tables'] as $table)
    <h2>{{ $table['title'] }}</h2>
    <table>
        <thead><tr>@foreach($table['columns'] as [$label, $align])<th @class(['r' => $align === 'right'])>{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse($table['rows'] as $row)
            <tr>@foreach($row as $i => $cell)<td @class(['r' => ($table['columns'][$i][1] ?? 'left') === 'right'])>{{ is_array($cell) ? $cell['text'] : $cell }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($table['columns']) }}">Nothing in this period.</td></tr>
        @endforelse
        </tbody>
        @if(! empty($table['foot']))
            <tfoot><tr>@foreach($table['foot'] as $i => $cell)<td @class(['r' => ($table['columns'][$i][1] ?? 'left') === 'right'])>{{ $cell }}</td>@endforeach</tr></tfoot>
        @endif
    </table>
    @if(! empty($table['note']))<div class="note">{{ $table['note'] }}</div>@endif
@endforeach
</body>
</html>
