<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Equipment handover {{ $asset->tag }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $asset->tag }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead', ['band' => \App\Support\Letterhead::bandFor(config('eoffice.ict_department', 'ICTD'))])
<h1>ICT EQUIPMENT HANDOVER FORM</h1>
<div class="box"><span class="small">Asset tag</span><br><span class="big">{{ $asset->tag }}</span></div>
<table class="kv">
    <tr><td class="k">Item</td><td>{{ $asset->category->label() }}: {{ trim($asset->make.' '.$asset->model) }}</td></tr>
    @if($asset->serial_number)<tr><td class="k">Serial number</td><td>{{ $asset->serial_number }}</td></tr>@endif
    @if($asset->description)<tr><td class="k">Description</td><td>{{ $asset->description }}</td></tr>@endif
    <tr><td class="k">Issued to</td><td>{{ $asset->holder?->name ?? '—' }}@if($asset->holder?->staff_id) ({{ $asset->holder->staff_id }})@endif @if($asset->holder?->designation)<br>{{ $asset->holder->designation }}@endif</td></tr>
    <tr><td class="k">Office</td><td>{{ $asset->whereabouts() }}</td></tr>
    <tr><td class="k">Issued on</td><td>{{ $issued?->created_at->format('j F Y') ?? '—' }}@if($issued?->user) by {{ $issued->user->name }}@endif</td></tr>
    @if($asset->warranty_until)<tr><td class="k">Warranty until</td><td>{{ $asset->warranty_until->format('j F Y') }}</td></tr>@endif
</table>
<p>I acknowledge receipt of the equipment above in good working order. I will use it for official work only, keep it safe, not install unapproved software
or lend it out, report any fault, loss or theft through the ICT help desk at once, and return it to ICT when I leave my post or when asked.</p>
<table class="kv" style="margin-top: 10mm">
    <tr><td class="k">Received by (signature and date)</td><td style="height: 14mm"></td></tr>
    <tr><td class="k">Issued by, for ICT (signature and date)</td><td style="height: 14mm"></td></tr>
</table>
<p class="small">Keep one copy on the officer's personal file and one with ICT.</p>
</body>
</html>
