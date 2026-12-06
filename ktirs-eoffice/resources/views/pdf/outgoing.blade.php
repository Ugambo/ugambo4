@php
    $meta = $document->meta ?? [];
    $date = ($document->approved_at ?? $document->sent_at ?? $document->created_at)->format('j F Y');
    $signature = $document->signatures->where('kind', 'approval')->last();
    $signatoryName = $signature?->signer_name ?? $document->addressedTo?->name;
    $signatoryTitle = $signature?->signer_designation ?? ($document->addressedTo?->designation ?: $document->addressedTo?->rank->label());
    $toLines = array_values(array_filter([
        trim(($meta['recipient_name'] ?? '').(! empty($meta['recipient_title']) ? ',' : '')),
        $meta['recipient_title'] ?? null,
        $meta['recipient_organisation'] ?? null,
    ]));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $document->reference }}</title>
@include('pdf.partials.styles')
<style>
    .refs td { padding: 0.6mm 0; font-size: 9.5pt; }
    .addressee { margin: 6mm 0 5mm; line-height: 1.35; }
    .letter-subject { font-weight: bold; text-transform: uppercase; text-decoration: underline; margin: 4mm 0; }
    .closing { margin-top: 6mm; }
</style>
</head>
<body>

@include('pdf.partials.footer')

@if($document->is_confidential)<div class="conf">CONFIDENTIAL</div>@endif

<div class="letterhead">
    @if($logo)<img src="{{ $logo }}" alt="">@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    @if($org['address'])<div class="small">{{ $org['address'] }}</div>@endif
    <div class="small">{{ collect([$org['phone'], $org['email'], $org['website']])->filter()->join(' · ') }}</div>
</div>

<table class="refs">
    <tr>
        <td>Our Ref: <strong>{{ $document->reference }}</strong></td>
        <td class="r">{{ $date }}</td>
    </tr>
    @if($document->file)
        <tr><td colspan="2">File No: {{ $document->file->file_number }}</td></tr>
    @endif
    @if(! empty($meta['their_reference']))
        <tr><td colspan="2">Your Ref: {{ $meta['their_reference'] }}@if(! empty($meta['their_date'])) of {{ \Illuminate\Support\Carbon::parse($meta['their_date'])->format('j F Y') }}@endif</td></tr>
    @endif
</table>

<div class="addressee">
    @foreach($toLines as $line){{ $line }}<br>@endforeach
    @if(! empty($meta['recipient_address'])){!! nl2br(e($meta['recipient_address'])) !!}<br>@endif
    @if(! empty($meta['recipient_email']))<span class="small">{{ $meta['recipient_email'] }}</span>@endif
</div>

<p>{{ $meta['salutation'] ?? 'Dear Sir/Madam,' }}</p>

<div class="letter-subject">{{ $document->subject }}</div>

@if($document->body)<div class="body">{!! $document->body !!}</div>@endif

<div class="closing">
    <p>Yours faithfully,</p>
    <div class="stamp-wrap">
        @if($signature && ($img = $signatureImages[$signature->id] ?? null))<img class="sig-img" src="{{ $img }}" alt="">@else<div style="height: 16mm;"></div>@endif
        @if($signature?->with_stamp)
            @if($stamp)<img class="stamp" src="{{ $stamp }}" alt="">
            @else<div class="stamp-box">{{ strtoupper($org['short']) }}<br>APPROVED<br>{{ $signature->signed_at->format('d/m/Y') }}</div>@endif
        @endif
    </div>
    <strong>{{ $signatoryName }}</strong><br>
    {{ $signatoryTitle }}<br>
    <span class="small">For: {{ $org['name'] }}</span>
</div>

@if($document->ccUsers->isNotEmpty())
    <p class="small" style="margin-top: 6mm;">cc: {{ $document->ccUsers->map(fn ($u) => $u->designation ?: $u->rank->label())->unique()->join('; ') }}</p>
@endif

@if($code)
<p class="small" style="margin-top: 5mm;">This letter was signed electronically. Scan the QR code or enter the verification code at the address below to confirm it is genuine and unaltered.</p>
@endif

</body>
</html>
