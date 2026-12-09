{{-- The Service's letterhead, compact, for forms and notices: seal, KATSINA STATE / INTERNAL REVENUE SERVICE,
     address, contacts and (when given) the band naming the office. Pass $logo and, optionally, $band. --}}
@php $lh = \App\Support\Letterhead::org(); @endphp
<div style="text-align: center; margin-bottom: 4mm;">
    @if($logo ?? null)<img src="{{ $logo }}" alt="" style="height: 17mm;"><br>@endif
    <div style="font-family: 'DejaVu Sans', sans-serif; font-weight: bold; color: #1f5c47; font-size: 14pt; line-height: 1.15; letter-spacing: 0.3pt;">{{ mb_strtoupper($lh['line1']) }}@if($lh['line2'])<br>{{ mb_strtoupper($lh['line2']) }}@endif</div>
    @if($lh['address'])<div style="font-size: 7.5pt; font-weight: bold; color: #333; margin-top: 0.8mm;">{{ $lh['address'] }}</div>@endif
    @if($lh['email'] || $lh['phone'])<div style="font-size: 7pt; color: #555;">@if($lh['email'])email: {{ $lh['email'] }}@endif @if($lh['phone']) GSM: {{ $lh['phone'] }}@endif</div>@endif
    @if($band ?? null)
        <div style="margin-top: 1.6mm;"><span style="background: #a8323f; color: #fff; font-family: 'DejaVu Serif', serif; font-weight: bold; font-size: 9pt; letter-spacing: 0.6pt; padding: 1mm 6mm; border-radius: 3mm;">{{ $band }}</span></div>
    @else
        <div style="border-bottom: 1.2pt solid #1f5c47; margin-top: 2mm;"></div>
    @endif
</div>
