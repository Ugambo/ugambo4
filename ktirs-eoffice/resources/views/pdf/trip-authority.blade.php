<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Trip authority {{ $trip->number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $trip->number }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead', ['band' => \App\Support\Letterhead::bandFor(config('eoffice.transport_department', 'AGSD'))])
<h1>TRIP AUTHORITY (MOVEMENT ORDER)</h1>
<div class="box"><span class="small">Request number</span><br><span class="big">{{ $trip->number }}</span></div>
<table class="kv">
    <tr><td class="k">Vehicle</td><td>{{ $trip->vehicle?->plate_number ?? '—' }} · {{ trim(($trip->vehicle?->make ?? '').' '.($trip->vehicle?->model ?? '')) }}@if($trip->vehicle) (fleet no. {{ $trip->vehicle->fleet_no }})@endif</td></tr>
    <tr><td class="k">Driver</td><td>{{ $trip->driver?->name ?? '—' }}@if($trip->driver?->staff_id) ({{ $trip->driver->staff_id }})@endif</td></tr>
    <tr><td class="k">Requested by</td><td>{{ $trip->requester->name }}@if($trip->requester->designation), {{ $trip->requester->designation }}@endif<br>{{ $trip->unitName() }}</td></tr>
    <tr><td class="k">Destination</td><td>{{ $trip->destination }}</td></tr>
    <tr><td class="k">Purpose</td><td>{{ $trip->purpose }}</td></tr>
    <tr><td class="k">Departure</td><td>{{ $trip->departs_at->format('l j F Y, g:i a') }}</td></tr>
    <tr><td class="k">Expected back</td><td>{{ $trip->returns_at->format('l j F Y, g:i a') }}</td></tr>
    <tr><td class="k">Passengers</td><td>{{ $trip->passengers }}@if($trip->passenger_names)<br>{{ $trip->passenger_names }}@endif</td></tr>
    <tr><td class="k">Approved by</td><td>{{ $trip->decider?->name ?? 'No approval needed' }}@if($trip->decided_at), {{ $trip->decided_at->format('j M Y') }}@endif</td></tr>
    <tr><td class="k">Allocated by</td><td>{{ $trip->allocator?->name ?? '—' }}@if($trip->allocated_at), {{ $trip->allocated_at->format('j M Y') }}@endif</td></tr>
</table>
<p>The driver named above is authorised to take this vehicle on official duty for the trip described, and to return it to the transport yard on completion.
The vehicle is not to be used for any other purpose or carry anyone not named here.</p>
<table class="kv" style="margin-top: 8mm">
    <tr><td class="k">Odometer at departure (km)</td><td style="height: 10mm"></td></tr>
    <tr><td class="k">Odometer on return (km)</td><td style="height: 10mm"></td></tr>
    <tr><td class="k">Date and time back</td><td style="height: 10mm"></td></tr>
    <tr><td class="k">Driver (signature)</td><td style="height: 12mm"></td></tr>
    <tr><td class="k">Transport officer (signature and date)</td><td style="height: 12mm"></td></tr>
</table>
<p class="small">Hand this form back to the transport unit with the readings when the vehicle returns.</p>
</body>
</html>
