<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $circular->reference }}</title>
@include('pdf.partials.styles')
<style>
    .refs td { padding: 0.6mm 0; font-size: 9.5pt; }
    .circ-subject { font-weight: bold; text-transform: uppercase; text-decoration: underline; margin: 5mm 0 4mm; text-align: center; }
    .ack { border: 0.8pt solid #14532d; padding: 2mm 3mm; font-size: 9pt; margin-top: 5mm; }
</style>
</head>
<body>

<div class="footer">
    <table><tr>
        <td>
            {{ $org['short'] }} e-Office · {{ $circular->reference ?? 'Draft circular' }}<br>
            @if($circular->verification_code)
                Verification code: <strong>{{ $circular->verification_code }}</strong><br>
                Check at {{ $verifyUrl }}
            @else
                Draft printed {{ now()->format('j M Y, H:i') }} — not issued.
            @endif
        </td>
        @if($qr)<td class="r" style="width: 20mm;"><img src="{{ $qr }}" style="height: 17mm;" alt=""></td>@endif
    </tr></table>
</div>
@unless($circular->verification_code)<div class="watermark">DRAFT</div>@endunless

<div class="letterhead">
    @if($logo)<img src="{{ $logo }}" alt="">@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    @if($org['address'])<div class="small">{{ $org['address'] }}</div>@endif
    <div class="small">{{ collect([$org['phone'], $org['email'], $org['website']])->filter()->join(' · ') }}</div>
</div>

<div class="title">CIRCULAR</div>

<table class="refs">
    <tr>
        <td>Ref: <strong>{{ $circular->reference ?? '—' }}</strong></td>
        <td class="r">{{ ($circular->published_at ?? now())->format('j F Y') }}</td>
    </tr>
    @if($circular->file)<tr><td colspan="2">File No: {{ $circular->file->file_number }}</td></tr>@endif
    <tr><td colspan="2">To: <strong>{{ $circular->audienceLabel() }}</strong></td></tr>
</table>

<div class="circ-subject">{{ $circular->title }}</div>

@if($circular->body)<div class="body">{!! $circular->body !!}</div>@endif

@if($circular->attachments->isNotEmpty())
    <p class="small">Enclosed (in the e-Office): {{ $circular->attachments->pluck('original_name')->join('; ') }}</p>
@endif

<div style="margin-top: 7mm;">
    @if($signature && $circular->verification_code)<img class="sig-img" src="{{ $signature }}" alt="">@else<div style="height: 16mm;"></div>@endif
    <br><strong>{{ $issuer->name }}</strong><br>
    {{ $issuer->designation ?: $issuer->rank->label() }}<br>
    <span class="small">For: {{ $org['name'] }}</span>
</div>

@if($circular->requires_ack)
    <div class="ack">All recipients are to acknowledge this circular in the e-Office.</div>
@endif
@if($circular->expires_on)
    <p class="small" style="margin-top: 3mm;">In force until {{ $circular->expires_on->format('j F Y') }}.</p>
@endif

@if($circular->verification_code)
<p class="small" style="margin-top: 5mm;">This circular was signed electronically. Scan the QR code or enter the verification code at the address below to confirm it is genuine and unaltered.</p>
@endif

</body>
</html>
