@php
    use App\Enums\StockVoucherKind as K;
    $q = fn ($n) => \App\Services\Stores\StoreService::qty($n);
    $isCount = $voucher->kind === K::Count;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $voucher->number }}</title>
<style>
    @page { margin: 14mm 14mm 16mm 14mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #111; line-height: 1.35; }
    .head { text-align: center; border-bottom: 1.5pt solid #14532d; padding-bottom: 3mm; margin-bottom: 4mm; }
    .head img { height: 16mm; }
    .org { font-size: 12pt; font-weight: bold; color: #14532d; }
    h1 { font-size: 12pt; margin: 2mm 0 0; letter-spacing: 0.5pt; }
    table { border-collapse: collapse; width: 100%; }
    .meta td { padding: 1mm 2mm 1mm 0; vertical-align: top; }
    .meta td.k { color: #555; width: 32mm; }
    .lines th { background: #14532d; color: #fff; text-align: left; padding: 1.5mm; font-size: 8pt; }
    .lines td { padding: 1.5mm; border-bottom: 0.4pt solid #ccc; }
    .r { text-align: right; }
    .sign { margin-top: 12mm; }
    .sign td { width: 33%; padding-right: 6mm; vertical-align: bottom; }
    .line { border-top: 0.6pt solid #333; padding-top: 1mm; font-size: 8pt; color: #444; }
    .foot { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #666; text-align: center; }
    .stamp { border: 1pt solid #14532d; color: #14532d; padding: 1mm 2mm; display: inline-block; font-size: 8pt; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} e-Office · {{ $voucher->number }} · printed {{ now()->format('j M Y, H:i') }}</div>
<div class="head">
    @if($logo)<img src="{{ $logo }}" alt=""><br>@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    <h1>{{ strtoupper($voucher->kind->label()) }}</h1>
    <div>No. <strong>{{ $voucher->number }}</strong> · {{ $voucher->occurred_at->format('j F Y, H:i') }}</div>
</div>

<table class="meta">
    <tr><td class="k">{{ $voucher->kind === K::Transfer ? 'From store' : 'Store' }}</td><td>{{ $voucher->store->name }} ({{ $voucher->store->code }})</td>
        @if($voucher->toStore)<td class="k">To store</td><td>{{ $voucher->toStore->name }}</td>@endif</tr>
    @if($voucher->supplier)<tr><td class="k">Supplier</td><td>{{ $voucher->supplier }}</td><td class="k">Invoice / LPO</td><td>{{ $voucher->supplier_reference ?: '—' }} / {{ $voucher->order_reference ?: '—' }}</td></tr>@endif
    @if($voucher->document)<tr><td class="k">Requisition</td><td>{{ $voucher->document->reference }}</td><td class="k">Directorate</td><td>{{ $voucher->directorate?->name ?? 'Office of the EC' }}</td></tr>@endif
    @if($voucher->party)<tr><td class="k">{{ $voucher->kind === K::Return ? 'Returned by' : 'Issued to' }}</td><td>{{ $voucher->party->name }}</td>
        @if($voucher->collected_by)<td class="k">Collected by</td><td>{{ $voucher->collected_by }}</td>@endif</tr>@endif
    @if($voucher->reason)<tr><td class="k">Reason</td><td colspan="3">{{ $voucher->reason->label() }}</td></tr>@endif
    @if($voucher->notes)<tr><td class="k">Notes</td><td colspan="3">{{ $voucher->notes }}</td></tr>@endif
</table>

<table class="lines" style="margin-top: 4mm;">
    <thead><tr><th>#</th><th>Code</th><th>Item</th><th>Unit</th>
        @if($isCount)<th class="r">On record</th><th class="r">Counted</th><th class="r">Difference</th>
        @else<th class="r">Quantity</th><th class="r">Unit cost (₦)</th><th class="r">Value (₦)</th>@endif</tr></thead>
    <tbody>
    @foreach($voucher->lines as $line)
        <tr><td>{{ $loop->iteration }}</td><td>{{ $line->item->code }}</td><td>{{ $line->item->name }}</td><td>{{ $line->item->unit }}</td>
            @if($isCount)<td class="r">{{ $q($line->system_quantity) }}</td><td class="r">{{ $q($line->counted_quantity) }}</td><td class="r">{{ $q($line->quantity) }}</td>
            @else<td class="r">{{ $q($line->quantity) }}</td><td class="r">{{ $line->unit_cost !== null ? number_format((float) $line->unit_cost, 2) : '—' }}</td><td class="r">{{ $line->unit_cost !== null ? number_format(abs($line->value()), 2) : '—' }}</td>@endif
        </tr>
    @endforeach
    </tbody>
    @unless($isCount)<tfoot><tr><td colspan="6" class="r"><strong>Total</strong></td><td class="r"><strong>{{ number_format((float) $voucher->total_value, 2) }}</strong></td></tr></tfoot>@endunless
</table>

<p style="margin-top: 4mm;"><span class="stamp">{{ strtoupper($voucher->status->label()) }}</span>
    @if($voucher->decider) Approved by {{ $voucher->decider->name }} on {{ $voucher->decided_at->format('j M Y') }}.@endif
    @if($voucher->acknowledged_at) Receipt confirmed in the e-Office by {{ $voucher->acknowledger?->name }} on {{ $voucher->acknowledged_at->format('j M Y, H:i') }}.@endif</p>

<table class="sign">
    <tr>
        <td><div style="height: 10mm;"></div><div class="line">{{ $voucher->kind === K::Receipt ? 'Received by (storekeeper)' : 'Issued by (storekeeper)' }}: {{ $voucher->recorder->name }}</div></td>
        <td><div style="height: 10mm;"></div><div class="line">{{ $voucher->kind === K::Receipt ? 'Inspected by' : ($voucher->kind === K::Issue ? 'Received by' : 'Witness') }}@if($voucher->kind === K::Issue && $voucher->party): {{ $voucher->party->name }}@endif</div></td>
        <td><div style="height: 10mm;"></div><div class="line">{{ $voucher->kind->needsApproval() ? 'Approved by' : 'Checked by' }}@if($voucher->decider): {{ $voucher->decider->name }}@endif</div></td>
    </tr>
</table>
</body>
</html>
