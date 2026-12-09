<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Retirement of travel advance {{ $t->number }}</title>
@include('pdf.partials.tps-head')
<style> table.kv td.r { text-align: right; } </style>
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $t->number }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead', ['band' => \App\Support\Letterhead::bandFor(config('eoffice.finance_department', 'FAD'))])
<h1>RETIREMENT OF TRAVEL ADVANCE</h1>
<div class="box"><span class="small">Reference</span><br><span class="big">{{ $t->number }}</span></div>
<table class="kv">
    <tr><td class="k">Officer</td><td>{{ $t->traveller->name }}@if($t->traveller->staff_id) ({{ $t->traveller->staff_id }})@endif · GL {{ str_pad((string) $t->grade_level, 2, '0', STR_PAD_LEFT) }}</td></tr>
    <tr><td class="k">Purpose</td><td>{{ $t->purpose }}</td></tr>
    <tr><td class="k">Destination</td><td>{{ $t->destination }} ({{ $t->scopeLabel() }}@if($t->distance_km){{ ', '.number_format($t->distance_km).' km there and back' }}@endif)</td></tr>
    @if($t->reason)<tr><td class="k">Reason</td><td>{{ $t->reason->name }}</td></tr>@endif
    <tr><td class="k">Approved period</td><td>{{ $t->departs_on->format('j M Y') }} to {{ $t->returns_on->format('j M Y') }} ({{ $t::nightsLabel($t->nights) }})</td></tr>
    <tr><td class="k">Returned</td><td>{{ $t->returned_on?->format('j M Y') }} ({{ $t::nightsLabel($t->actual_nights) }})</td></tr>
</table>
<table class="kv">
    <tr><td class="k"></td><td class="r"><strong>Approved</strong></td><td class="r"><strong>Spent</strong></td></tr>
    <tr><td class="k">Allowance ({{ $t->allowanceBasis($t->actual_nights ?? $t->nights) }})</td><td class="r">{{ \App\Models\TravelRequest::naira($t->allowance) }}</td><td class="r">{{ \App\Models\TravelRequest::naira($t->actual_allowance) }}</td></tr>
    <tr><td class="k">Fare</td><td class="r">{{ \App\Models\TravelRequest::naira($t->fare) }}</td><td class="r">{{ \App\Models\TravelRequest::naira($t->actual_fare) }}</td></tr>
    <tr><td class="k">Other costs</td><td class="r">{{ \App\Models\TravelRequest::naira($t->other_costs) }}</td><td class="r">{{ \App\Models\TravelRequest::naira($t->actual_other) }}</td></tr>
    <tr><td class="k"><strong>Total</strong></td><td class="r"><strong>{{ \App\Models\TravelRequest::naira($t->estimate) }}</strong></td><td class="r"><strong>{{ \App\Models\TravelRequest::naira($t->actual_total) }}</strong></td></tr>
    <tr><td class="k">Advance paid</td><td class="r"></td><td class="r">{{ \App\Models\TravelRequest::naira($t->advance_paid ?? 0) }}@if($t->advance_reference)<br><span class="small">{{ $t->advance_reference }}</span>@endif</td></tr>
    <tr><td class="k"><strong>Balance</strong></td><td colspan="2" class="r"><strong>{{ ucfirst($balanceText) }}</strong></td></tr>
</table>
<p><strong>Report of the trip</strong></p>
<p style="white-space: pre-line">{{ $t->report }}</p>
<table class="kv">
    <tr><td class="k">Receipts attached</td><td>{{ $t->attachments->where('category', 'receipt')->count() }}</td></tr>
    <tr><td class="k">Sent by the officer</td><td>{{ $t->submitted_at?->format('j M Y') }}</td></tr>
    @if($t->retired_at)<tr><td class="k">Accepted by Finance &amp; Accounts</td><td>{{ $t->retirer?->name }} · {{ $t->retired_at->format('j M Y') }}@if($t->settled_reference) · {{ $t->settled_reference }}@endif</td></tr>
    @else<tr><td class="k">Finance &amp; Accounts</td><td>Being checked</td></tr>@endif
</table>
</body>
</html>
