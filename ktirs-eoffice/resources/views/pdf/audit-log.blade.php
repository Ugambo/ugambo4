<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Audit log</title>
<style>
    @page { margin: 10mm 10mm 13mm 10mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 7pt; color: #111; line-height: 1.25; }
    .head { border-bottom: 1.5pt solid #14532d; padding-bottom: 2mm; margin-bottom: 3mm; }
    .head img { height: 11mm; float: left; margin-right: 3mm; }
    .org { font-size: 10pt; font-weight: bold; color: #14532d; }
    h1 { font-size: 11pt; margin: 1mm 0 0; }
    table { border-collapse: collapse; width: 100%; }
    th { background: #14532d; color: #fff; text-align: left; padding: 1mm; font-size: 6.5pt; }
    td { padding: 0.8mm 1mm; border-bottom: 0.3pt solid #d1d5db; vertical-align: top; word-wrap: break-word; }
    .d { font-family: "DejaVu Sans Mono", monospace; font-size: 6pt; color: #444; }
    .foot { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 6.5pt; color: #666; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} e-Office audit log · printed {{ now()->format('j M Y, H:i') }} by {{ $printedBy->name }} · confidential</div>
<div class="head">
    @if($logo)<img src="{{ $logo }}" alt="">@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    <h1>Audit log</h1>
    <div>
        {{ number_format($total) }} {{ \Illuminate\Support\Str::plural('entry', $total) }}@if($total > $limit) — the latest {{ number_format($limit) }} are printed; export to Excel for all of them @endif.
        @if($filters) Filters: {{ collect($filters)->map(fn ($v, $k) => $k.' = '.$v)->join('; ') }}@endif
    </div>
    <div style="clear: both;"></div>
</div>
<table>
    <thead><tr><th style="width: 17mm;">When</th><th style="width: 32mm;">Who</th><th style="width: 55mm;">What</th><th style="width: 45mm;">About</th><th style="width: 22mm;">IP</th><th>Details</th></tr></thead>
    <tbody>
    @foreach($activities as $a)
        <tr>
            <td>{{ $a->created_at->format('Y-m-d H:i:s') }}</td>
            <td>{{ $a->causer?->name ?? 'System / not signed in' }}</td>
            <td>[{{ $a->log_name }}] {{ ucfirst($a->description) }}</td>
            <td>{{ \App\Http\Controllers\Admin\AuditLogController::subjectLabel($a) }}</td>
            <td>{{ $a->properties['ip'] ?? '' }}</td>
            <td class="d">{{ \Illuminate\Support\Str::limit(\App\Http\Controllers\Admin\AuditLogController::details($a), 300) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
</body>
</html>
