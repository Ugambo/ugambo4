@php
    $meta = $document->meta ?? [];
    $files = $document->attachments->where('category', 'scan');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Acknowledgment {{ $document->reference }}</title>
<style>
    @page { margin: 12mm 12mm 14mm 12mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #111; line-height: 1.4; }
    .letterhead { text-align: center; border-bottom: 1.5pt solid #14532d; padding-bottom: 2mm; margin-bottom: 3mm; }
    .letterhead img { height: 14mm; }
    .org { font-size: 11pt; font-weight: bold; color: #14532d; margin-top: 1mm; }
    .small { font-size: 7.5pt; color: #444; }
    .title { text-align: center; font-weight: bold; letter-spacing: 2pt; font-size: 10.5pt; margin: 2mm 0 3mm; }
    .regno { text-align: center; border: 1.2pt solid #14532d; padding: 2.5mm; margin-bottom: 3mm; }
    .regno .n { font-size: 14pt; font-weight: bold; font-family: "DejaVu Sans Mono", monospace; letter-spacing: 0.5pt; }
    table { border-collapse: collapse; width: 100%; }
    td { padding: 1.2mm 0; vertical-align: top; border-bottom: 0.3pt solid #e5e7eb; }
    td.k { width: 32mm; color: #555; }
    .sign { margin-top: 10mm; }
    .sign td { border: none; width: 50%; padding-top: 10mm; }
    .line { border-top: 0.5pt solid #333; padding-top: 1mm; font-size: 8pt; }
    .stampbox { border: 0.6pt dashed #999; height: 22mm; text-align: center; color: #aaa; font-size: 7.5pt; padding-top: 9mm; }
</style>
</head>
<body>
<div class="letterhead">
    @if($logo)<img src="{{ $logo }}" alt="">@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    @if($org['address'])<div class="small">{{ $org['address'] }}</div>@endif
    <div class="small">{{ collect(['Registry', $org['phone'], $org['email']])->filter()->join(' · ') }}</div>
</div>

<div class="title">ACKNOWLEDGMENT OF RECEIPT</div>

<div class="regno">
    <div class="small">Registry number</div>
    <div class="n">{{ $document->reference }}</div>
</div>

<table>
    <tr><td class="k">Received</td><td>{{ $document->received_at?->format('l j F Y, H:i') }}@if($document->received_via) · {{ $document->received_via->label() }}@endif</td></tr>
    <tr><td class="k">From</td><td><strong>{{ $document->external_party }}</strong>@if(! empty($meta['sender_name']))<br>{{ $meta['sender_name'] }}@endif</td></tr>
    @if($document->external_reference)<tr><td class="k">Your reference</td><td>{{ $document->external_reference }}</td></tr>@endif
    @if($document->external_date)<tr><td class="k">Letter dated</td><td>{{ $document->external_date->format('j F Y') }}</td></tr>@endif
    <tr><td class="k">Subject</td><td>{{ $document->is_confidential ? 'Confidential correspondence' : $document->subject }}</td></tr>
    <tr><td class="k">Addressed to</td><td>{{ $document->addressedTo ? ($document->addressedTo->designation ?: $document->addressedTo->rank->label()) : '—' }}</td></tr>
    @if(! empty($meta['enclosures']))<tr><td class="k">Enclosures</td><td>{{ $meta['enclosures'] }}</td></tr>@endif
    <tr><td class="k">Received by</td><td>{{ $document->creator->name }}, {{ $document->creator->designation ?: 'Registry' }}</td></tr>
</table>

<table class="sign">
    <tr>
        <td><div class="stampbox">Registry stamp</div></td>
        <td style="padding-left: 6mm;"><div class="line">Signature, Registry officer</div></td>
    </tr>
</table>

<p class="small" style="margin-top: 5mm;">
    This slip confirms that the letter above was received by the {{ $org['short'] }} Registry. It does not confirm
    that its contents are accepted. Please quote the registry number in any enquiry about this letter.
</p>
<p class="small">Printed {{ now()->format('j M Y, H:i') }} by {{ $printedBy->name }}.</p>
</body>
</html>
