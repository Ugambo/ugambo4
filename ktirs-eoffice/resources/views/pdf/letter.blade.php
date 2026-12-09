@php
    use App\Enums\DocumentType;
    use App\Support\Letterhead;
    $meta = $document->meta ?? [];
    $outgoing = $document->type === DocumentType::Outgoing;
    $date = Letterhead::date($document->approved_at ?? $document->sent_at ?? $document->created_at);
    $approval = $document->signatures->where('kind', 'approval')->last();
    $authorSig = $document->signatures->firstWhere('kind', 'author');

    if ($outgoing) {
        // Signed by whoever approved it (else the principal it was written for), for the Service
        $signature = $approval;
        $signatoryName = $approval?->signer_name ?? $document->addressedTo?->name;
        $signatoryTitle = $approval?->signer_designation ?? ($document->addressedTo?->designation ?: $document->addressedTo?->rank->label());
        $toLines = array_values(array_filter([
            trim(($meta['recipient_name'] ?? '').(! empty($meta['recipient_title']) || ! empty($meta['recipient_organisation']) ? ',' : '')),
            $meta['recipient_title'] ?? null,
            $meta['recipient_organisation'] ?? null,
        ]));
        $address = $meta['recipient_address'] ?? null;
        $yourRef = trim(($meta['their_reference'] ?? '').(! empty($meta['their_date']) ? ' of '.Letterhead::date($meta['their_date']) : ''));
    } else {
        // An internal letter: to an officer, through (u.f.s.) the officers it passes, signed by its writer
        $signature = $authorSig;
        $signatoryName = $document->creator->name;
        $signatoryTitle = $document->creator->designation ?: $document->creator->rank->label();
        $to = $document->addressedTo;
        $through = $document->plannedRoute()->slice(0, -1)->values();
        $toLines = [];
        if ($to) {
            $toLines[] = $to->name.',';
            if ($through->isNotEmpty()) {
                $toLines[] = 'u.f.s.';
                array_push($toLines, ...Letterhead::addressLines($through->first()));
            } else {
                array_push($toLines, ...Letterhead::addressLines($to));
            }
            $toLines[] = Letterhead::org()['name'].'.';
        }
        $address = null;
        $yourRef = $document->related?->reference ?? '';
    }
    $band = Letterhead::band($document->directorate, $document->creator);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $document->reference }}</title>
<style>
    @page { margin: 70mm 22mm 34mm 24mm; }
    body { font-family: 'DejaVu Serif', serif; font-size: 11pt; color: #111; line-height: 1.5; }
    .refs { width: 100%; border-collapse: collapse; font-family: 'DejaVu Sans', sans-serif; }
    .refs td { padding: 1.2mm 0 0; vertical-align: bottom; font-size: 8.5pt; }
    .refs .k { font-weight: bold; color: #333; width: 20mm; }
    .refs .v { border-bottom: 0.6pt solid #333; font-family: 'DejaVu Serif', serif; font-size: 10.5pt; padding: 0 1mm 0.4mm; }
    .addressee { margin: 7mm 0 5mm; line-height: 1.4; }
    .subject { text-align: center; font-weight: bold; text-transform: uppercase; text-decoration: underline; margin: 4mm 0 4mm; }
    .body { text-align: justify; }
    .body p, .body div { margin: 0 0 3mm; }
    .closing { margin-top: 6mm; }
    .sig { margin-left: 88mm; text-align: left; }
    .sig img { height: 17mm; max-width: 55mm; }
    .sig .name { font-weight: bold; }
    .sig .title { font-weight: bold; font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; }
    .stamp-wrap { position: relative; }
    .stamp { position: absolute; left: 30mm; top: -6mm; height: 26mm; opacity: 0.85; }
    .stamp-box { position: absolute; left: 32mm; top: -2mm; border: 2pt solid #1d4ed8; color: #1d4ed8; border-radius: 4mm; padding: 1.5mm 3mm; font-family: 'DejaVu Sans', sans-serif; font-size: 7.5pt; font-weight: bold; text-align: center; opacity: 0.8; }
    .small { font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; color: #444; }
    .verify { position: fixed; top: 196mm; left: -10mm; width: 182mm; font-family: 'DejaVu Sans', sans-serif; font-size: 6.8pt; color: #555; }
    .verify td { vertical-align: bottom; }
    .watermark { position: fixed; top: 70mm; left: 0; right: 0; text-align: center; font-family: 'DejaVu Sans', sans-serif; font-size: 50pt; color: #e5e7eb; transform: rotate(-30deg); }
    .conf { text-align: center; font-weight: bold; color: #b91c1c; letter-spacing: 3pt; font-size: 9pt; font-family: 'DejaVu Sans', sans-serif; }
</style>
</head>
<body>

@include('pdf.partials.letter-frame', ['logo' => $logo, 'band' => $band])

<div class="verify"><table style="width: 100%;"><tr>
    <td>{{ $org['short'] }} e-Office · {{ $document->reference }}@if($version) · signed version {{ $version }}@endif<br>
        @if($code)Verification code: <strong>{{ $code }}</strong> · check at {{ $verifyUrl }}@else Unsigned working copy printed {{ now()->format('j M Y, H:i') }}: not valid for official use.@endif</td>
    @if($qr)<td style="width: 14mm; text-align: right;"><img src="{{ $qr }}" style="height: 13mm;" alt=""></td>@endif
</tr></table></div>
@unless($code)<div class="watermark">UNSIGNED COPY</div>@endunless

@if($document->is_confidential)<div class="conf">CONFIDENTIAL</div>@endif

<table class="refs">
    <tr><td class="k">OUR REF:</td><td class="v" style="width: 72mm;">{{ $document->reference }}</td><td></td>
        <td class="k" style="width: 11mm; text-align: right; padding-right: 1.5mm;">Date:</td><td class="v" style="width: 46mm;">{{ $date }}</td></tr>
    <tr><td class="k">YOUR REF:</td><td class="v">{{ $yourRef }}</td><td colspan="3"></td></tr>
    @if($document->file)<tr><td class="k">FILE NO:</td><td class="v">{{ $document->file->file_number }}</td><td colspan="3"></td></tr>@endif
</table>

<div class="addressee">
    @foreach($toLines as $line){{ $line }}<br>@endforeach
    @if($address){!! nl2br(e($address)) !!}<br>@endif
</div>

@if($outgoing)<p>{{ $meta['salutation'] ?? 'Dear Sir/Madam,' }}</p>@endif

<div class="subject">{{ $document->subject }}</div>

@if($document->body)<div class="body">{!! $document->body !!}</div>@endif

<div class="closing">
    @if($outgoing)<p>Yours faithfully,</p>@endif
    <div class="sig">
        <div class="stamp-wrap">
            @if($signature && ($img = $signatureImages[$signature->id] ?? null))<img src="{{ $img }}" alt="">@else<div style="height: 15mm;"></div>@endif
            @if($signature?->with_stamp)
                @if($stamp)<img class="stamp" src="{{ $stamp }}" alt="">
                @else<div class="stamp-box">{{ strtoupper($org['short']) }}<br>APPROVED<br>{{ $signature->signed_at->format('d/m/Y') }}</div>@endif
            @endif
        </div>
        <div class="name">{{ $signatoryName }}</div>
        <div class="title">{{ $signatoryTitle }}</div>
    </div>
</div>

@if($document->ccUsers->isNotEmpty())
    <p class="small" style="margin-top: 6mm;">cc: {{ $document->ccUsers->map(fn ($u) => $u->designation ?: $u->rank->label())->unique()->join('; ') }}</p>
@endif

</body>
</html>
