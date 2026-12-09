<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Approval to travel {{ $t->number }}</title>
@include('pdf.partials.tps-head')
<style> table.kv td.r { text-align: right; } </style>
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $t->number }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead', ['band' => \App\Support\Letterhead::bandFor(config('eoffice.finance_department', 'FAD'))])
<h1>APPROVAL TO TRAVEL ON DUTY</h1>
<div class="box"><span class="small">Reference</span><br><span class="big">{{ $t->number }}</span></div>
<table class="kv">
    <tr><td class="k">Officer</td><td>{{ $t->traveller->name }}@if($t->traveller->staff_id) ({{ $t->traveller->staff_id }})@endif @if($t->traveller->designation)<br>{{ $t->traveller->designation }}@endif
        <br>{{ $t->department?->name ?? $t->directorate?->name }}</td></tr>
    <tr><td class="k">Grade level</td><td>GL {{ str_pad((string) $t->grade_level, 2, '0', STR_PAD_LEFT) }}</td></tr>
    @if($t->reason)<tr><td class="k">Reason</td><td>{{ $t->reason->name }}</td></tr>@endif
    <tr><td class="k">Purpose</td><td>{{ $t->purpose }}</td></tr>
    <tr><td class="k">Destination</td><td>{{ $t->destination }} ({{ $t->scopeLabel() }}@if($t->distance_km){{ ', '.number_format($t->distance_km).' km there and back' }}@endif)</td></tr>
    <tr><td class="k">Period</td><td>{{ $t->departs_on->isSameDay($t->returns_on) ? $t->departs_on->format('l j F Y') : $t->departs_on->format('l j F Y').' to '.$t->returns_on->format('l j F Y') }} ({{ $t::nightsLabel($t->nights) }})</td></tr>
    <tr><td class="k">Means of travel</td><td>{{ $t->modeLabel() }}</td></tr>
    @if($t->document)<tr><td class="k">Invitation</td><td>{{ $t->document->reference }}: {{ $t->document->subject }}</td></tr>@endif
</table>
<table class="kv">
    <tr><td class="k">Allowance</td><td>{{ $t->allowanceBasis() }}</td><td class="r">{{ \App\Models\TravelRequest::naira($t->allowance) }}</td></tr>
    <tr><td class="k">Fare</td><td></td><td class="r">{{ \App\Models\TravelRequest::naira($t->fare) }}</td></tr>
    <tr><td class="k">Other costs</td><td>{{ $t->other_note }}</td><td class="r">{{ \App\Models\TravelRequest::naira($t->other_costs) }}</td></tr>
    <tr><td class="k"><strong>Estimate</strong></td><td></td><td class="r"><strong>{{ \App\Models\TravelRequest::naira($t->estimate) }}</strong></td></tr>
    <tr><td class="k">Advance requested</td><td></td><td class="r">{{ \App\Models\TravelRequest::naira($t->advance_requested) }}</td></tr>
    @if($t->advance_paid !== null)<tr><td class="k">Advance paid</td><td>{{ $t->advance_paid_on?->format('j M Y') }} · {{ $t->advance_reference }}</td><td class="r">{{ \App\Models\TravelRequest::naira($t->advance_paid) }}</td></tr>@endif
</table>
<table class="kv">
    @if($t->recommender && $t->recommended_at)<tr><td class="k">Recommended by</td><td>{{ $t->recommender->name }}@if($t->recommender->designation), {{ $t->recommender->designation }}@endif · {{ $t->recommended_at->format('j M Y') }}</td></tr>@endif
    <tr><td class="k">Approved by</td><td>@if($t->approved_by === $t->traveller_id)No approval needed @else{{ $t->approvedBy?->name }}@if($t->approvedBy?->designation), {{ $t->approvedBy->designation }}@endif @endif · {{ $t->approved_at?->format('j M Y') }}</td></tr>
</table>
<p>The officer named above is approved to travel on official duty as described. The advance is to be retired with Finance &amp; Accounts, with a
report of the trip and receipts, within {{ (int) \App\Models\Setting::get('travel_retire_days', 10) }} working days of return: by {{ $t->retireBy()->format('l j F Y') }}.
An advance not retired may be recovered from salary.</p>
<p class="small">Approved in the {{ $org['short'] }} e-Office. Check this approval against {{ $t->number }} in the e-Office.</p>
</body>
</html>
