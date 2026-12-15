<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Gate pass {{ $pass->number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $pass->number }} · Gate pass · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<h1>GATE PASS</h1>
<table class="kv">
    <tr><td class="k">Pass number</td><td><strong>{{ $pass->number }}</strong></td></tr>
    <tr><td class="k">Status</td><td>{{ $pass->status->label() }}</td></tr>
    <tr><td class="k">Asked for by</td><td>{{ $pass->requester?->name }}{{ $pass->requester?->designation ? ', '.$pass->requester->designation : '' }}<br>{{ $pass->directorate?->name }}</td></tr>
    <tr><td class="k">Carried by</td><td>{{ $pass->carrier_name ?: $pass->requester?->name }}</td></tr>
    <tr><td class="k">Reason</td><td>{{ $pass->reason->label() }}{{ $pass->destination ? ', to '.$pass->destination : '' }}</td></tr>
    <tr><td class="k">To come back</td><td>{{ $pass->returnable ? 'Yes'.($pass->expected_return_on ? ', by '.$pass->expected_return_on->format('j F Y') : '') : 'No' }}</td></tr>
    <tr><td class="k">Items</td><td style="white-space: pre-line">{{ $pass->items }}</td></tr>
    <tr><td class="k">Approved by</td><td>{{ $pass->decided_at ? $pass->approver?->name.', '.$pass->decided_at->format('j M Y, H:i') : 'Not yet approved' }}</td></tr>
    @if($pass->out_at)<tr><td class="k">Out at the gate</td><td>{{ $pass->out_at->format('j M Y, H:i') }} ({{ $pass->outBy?->name }})</td></tr>@endif
    @if($pass->returned_at)<tr><td class="k">Back in</td><td>{{ $pass->returned_at->format('j M Y, H:i') }} ({{ $pass->returnedBy?->name }}){{ $pass->return_note ? ': '.$pass->return_note : '' }}</td></tr>@endif
</table>
<p class="small">Security will check the items against this pass at the gate. A pass is good only for the items listed above.</p>
<table style="width: 100%; margin-top: 14mm"><tr>
    <td style="width: 50%">______________________________<br>{{ $pass->approver?->name }}<br><span class="small">Approving officer</span></td>
    <td>______________________________<br>&nbsp;<br><span class="small">Security officer at the gate</span></td>
</tr></table>
</body>
</html>
