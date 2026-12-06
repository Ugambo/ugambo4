<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>File index {{ $file->file_number }}</title>
<style>
    @page { margin: 14mm 14mm 16mm 14mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #111; line-height: 1.35; }
    .letterhead { text-align: center; border-bottom: 1.5pt solid #14532d; padding-bottom: 2mm; margin-bottom: 4mm; }
    .letterhead img { height: 15mm; }
    .org { font-size: 11.5pt; font-weight: bold; color: #14532d; margin-top: 1mm; }
    .small { font-size: 7.5pt; color: #444; }
    .jacket { border: 1.2pt solid #14532d; padding: 3mm 4mm; margin-bottom: 4mm; }
    .jacket .n { font-family: "DejaVu Sans Mono", monospace; font-size: 13pt; font-weight: bold; }
    .jacket .t { font-size: 11pt; font-weight: bold; margin-top: 1mm; }
    .class { float: right; border: 1pt solid #111; padding: 1mm 3mm; font-weight: bold; letter-spacing: 1pt; font-size: 8.5pt; }
    .class.confidential { border-color: #b91c1c; color: #b91c1c; }
    table.items { border-collapse: collapse; width: 100%; }
    table.items th { background: #14532d; color: #fff; text-align: left; padding: 1.5mm; font-size: 8pt; }
    table.items td { padding: 1.5mm; border-bottom: 0.3pt solid #d1d5db; vertical-align: top; }
    td.f { width: 12mm; text-align: center; font-weight: bold; font-family: "DejaVu Sans Mono", monospace; }
    td.d { width: 22mm; white-space: nowrap; }
    td.r { width: 48mm; font-family: "DejaVu Sans Mono", monospace; font-size: 7.5pt; }
    tr.removed td { color: #999; text-decoration: line-through; }
    .foot { margin-top: 5mm; font-size: 7.5pt; color: #555; }
</style>
</head>
<body>
<div class="letterhead">
    @if($logo)<img src="{{ $logo }}" alt="">@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    @if($org['address'])<div class="small">{{ $org['address'] }}</div>@endif
</div>

<div class="jacket">
    <span class="class {{ $file->classification->value }}">{{ strtoupper($file->classification->label()) }}</span>
    <div class="n">{{ $file->file_number }}</div>
    <div class="t">{{ $file->title }}</div>
    <div class="small">
        {{ $file->category->label() }} · {{ $file->directorate?->name ?? 'Office of the Executive Chairman' }}@if($file->department) · {{ $file->department->name }}@endif
        · Custodian: {{ $file->custodian?->name }}@if($file->location) · Kept at {{ $file->location }}@endif
        · Opened {{ $file->opened_on?->format('j M Y') ?? '—' }}@if($file->isClosed()) · Closed {{ $file->closed_on?->format('j M Y') }}@endif
    </div>
</div>

<table class="items">
    <thead><tr><th>Folio</th><th>Date</th><th>Reference</th><th>Subject / description</th></tr></thead>
    <tbody>
    @forelse($items as $item)
        <tr @class(['removed' => $item->trashed()])>
            <td class="f">{{ $item->folio }}</td>
            <td class="d">{{ $item->item_date?->format('d/m/Y') ?? '—' }}</td>
            <td class="r">{{ $item->reference ?? '—' }}</td>
            <td>{{ $item->title }}@if($item->trashed()) <span style="text-decoration:none">(taken out: {{ $item->removal_reason }})</span>@endif</td>
        </tr>
    @empty
        <tr><td colspan="4" style="text-align:center; color:#777;">No folios yet.</td></tr>
    @endforelse
    </tbody>
</table>

<p class="foot">Printed from the KTIRS e-Office on {{ now()->format('j M Y, H:i') }} by {{ $printedBy->name }}. The e-Office copy of this file is the authoritative record.</p>
</body>
</html>
