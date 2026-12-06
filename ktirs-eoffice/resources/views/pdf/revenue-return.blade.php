@php
    $n = fn ($a) => \App\Http\Controllers\Revenue\ReturnController::naira($a);
    $pc = fn ($a, $t) => \App\Http\Controllers\Revenue\ReturnController::percent($a, $t);
    $targetTotal = array_sum($targets);
    $stepBy = fn ($action) => $return->steps->where('action', $action)->last();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $return->reference }}</title>
<style>
    @page { margin: 14mm 14mm 16mm 14mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #111; line-height: 1.35; }
    .head { text-align: center; border-bottom: 1.5pt solid #14532d; padding-bottom: 3mm; margin-bottom: 4mm; }
    .head img { height: 16mm; }
    .org { font-size: 12pt; font-weight: bold; color: #14532d; }
    h1 { font-size: 12pt; margin: 2mm 0 0; letter-spacing: 0.5pt; }
    table { border-collapse: collapse; width: 100%; }
    .meta td { padding: 1mm 2mm 1mm 0; vertical-align: top; }
    .meta td.k { color: #555; width: 34mm; }
    .lines th { background: #14532d; color: #fff; text-align: left; padding: 1.5mm; font-size: 8pt; }
    .lines td { padding: 1.5mm; border-bottom: 0.4pt solid #ccc; }
    .lines tfoot td { font-weight: bold; border-top: 1pt solid #333; }
    .r { text-align: right; }
    .sign { margin-top: 12mm; }
    .sign td { width: 33%; padding-right: 6mm; vertical-align: bottom; }
    .line { border-top: 0.6pt solid #333; padding-top: 1mm; font-size: 8pt; color: #444; }
    .foot { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #666; text-align: center; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} e-Office · {{ $return->reference }} · {{ $return->status->label() }} · printed {{ now()->format('j M Y, H:i') }}</div>
<div class="head">
    @if($logo)<img src="{{ $logo }}" alt=""><br>@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    <h1>MONTHLY COLLECTION RETURN</h1>
    <div>{{ $return->centre->name }} · <strong>{{ $return->periodLabel() }}</strong> · {{ $return->reference }}</div>
</div>

<table class="meta">
    <tr><td class="k">Office</td><td>{{ $return->centre->name }} ({{ $return->centre->directorate?->name }})</td><td class="k">Status</td><td>{{ $return->status->label() }}</td></tr>
    <tr><td class="k">Due by</td><td>{{ $return->dueOn()->format('j F Y') }}</td><td class="k">Submitted</td><td>{{ $return->submitted_at?->format('j F Y') ?? '—' }}@if($return->daysLate()) ({{ $return->daysLate() }} days late)@endif</td></tr>
</table>

<table class="lines" style="margin-top: 4mm">
    <thead><tr><th>Tax head</th><th class="r">Target</th><th class="r">Collected</th><th class="r">Achieved</th><th class="r">Banked</th><th class="r">Receipts</th></tr></thead>
    <tbody>
    @foreach($return->lines->sortBy(fn ($l) => $l->taxHead->sort_order) as $line)
        @php $t = $targets[$line->tax_head_id] ?? 0; @endphp
        <tr><td>{{ $line->taxHead->name }}@if($line->note)<br><span style="color:#555">{{ $line->note }}</span>@endif</td><td class="r">{{ $t ? $n($t) : '—' }}</td><td class="r">{{ $n($line->collected) }}</td>
            <td class="r">{{ $pc((float) $line->collected, $t) }}</td><td class="r">{{ $n($line->banked) }}</td><td class="r">{{ $line->receipts ?? '—' }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><td>Total</td><td class="r">{{ $targetTotal ? $n($targetTotal) : '—' }}</td><td class="r">{{ $n($return->total_collected) }}</td>
        <td class="r">{{ $pc((float) $return->total_collected, $targetTotal) }}</td><td class="r">{{ $n($return->total_banked) }}</td><td></td></tr></tfoot>
</table>

@if($return->remarks)<p style="margin-top: 4mm"><strong>Remarks:</strong> {{ $return->remarks }}</p>@endif

<table class="sign">
    <tr>
        @foreach([['prepared', 'Prepared by'], ['submitted', 'Certified and submitted by'], [$return->centre->isAreaOffice() ? 'verified' : 'accepted', $return->centre->isAreaOffice() ? 'Verified by (Director)' : 'Accepted by (Revenue Accounting)']] as [$action, $label])
            @php $s = $stepBy($action); @endphp
            <td><div style="min-height: 8mm">{{ $s?->user?->name }}<br><span style="color:#555">{{ $s?->created_at?->format('j M Y') }}</span></div><div class="line">{{ $label }}</div></td>
        @endforeach
    </tr>
</table>
@if($return->centre->isAreaOffice() && ($s = $stepBy('accepted')))
    <p style="margin-top: 4mm">Accepted by Revenue Accounting: {{ $s->user?->name }}, {{ $s->created_at?->format('j F Y') }}.</p>
@endif
</body>
</html>
