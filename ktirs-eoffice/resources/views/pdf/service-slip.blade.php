<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Acknowledgment {{ $number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $number }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead', ['band' => \App\Support\Letterhead::bandFor(config('eoffice.taxpayer_service_department', 'TSD'))])
<h1>ACKNOWLEDGMENT</h1>
<p>Thank you for contacting the {{ $org['short'] }} Taxpayer Service. Your {{ $what }} has been received. Please quote this number whenever you contact us about it.</p>
<div class="box"><span class="small">Reference number</span><br><span class="big">{{ $number }}</span></div>
<table class="kv">
    @foreach($rows as $k => $v)
        @if($v !== null && $v !== '')<tr><td class="k">{{ $k }}</td><td>{!! nl2br(e($v)) !!}</td></tr>@endif
    @endforeach
</table>
<p>{{ $promise }}</p>
<p class="small" style="margin-top: 8mm">Received by {{ $receivedBy }} at {{ $office }}. This slip is not a receipt for any payment: {{ $org['short'] }} staff do not take cash. Pay only at the collecting banks or on the State's payment platform.</p>
</body>
</html>
