{{-- The letter paper, as printed: the letterhead at the top of every page, a rounded double frame with the band
     naming the office on its top edge, and the slogan beneath. Needs @page margins of 70mm 22mm 34mm 24mm
     (the positions below are measured from that content box). Pass $logo and $band. --}}
@php $lh = \App\Support\Letterhead::org(); @endphp
<style>
    .lf-head { position: fixed; top: -65mm; left: -24mm; width: 210mm; text-align: center; }
    .lf-head img { height: 20mm; }
    .lf-name { font-family: 'DejaVu Sans', sans-serif; font-weight: bold; color: #1f5c47; font-size: 18pt; line-height: 1.1; letter-spacing: 0.4pt; margin-top: 1mm; }
    .lf-addr { font-size: 7.6pt; font-weight: bold; color: #333; margin-top: 0.6mm; }
    .lf-contact { font-size: 7.2pt; color: #333; }
    .lf-frame { position: fixed; top: -9mm; left: -14mm; width: 190mm; height: 223mm; border: 1.6pt solid #3a3a3a; border-radius: 6mm; }
    .lf-frame-in { position: fixed; top: -7.8mm; left: -12.8mm; width: 187.6mm; height: 220.6mm; border: 0.6pt solid #3a3a3a; border-radius: 5mm; }
    .lf-band { position: fixed; top: -12.4mm; left: -24mm; width: 210mm; text-align: center; }
    .lf-band span { background: #a8323f; color: #fff; font-family: 'DejaVu Serif', serif; font-weight: bold; font-size: 10.5pt; letter-spacing: 0.8pt; padding: 1.2mm 9mm; border-radius: 3.5mm; border: 0.8pt solid #7d1f2b; }
    .lf-slogan { position: fixed; top: 216.5mm; left: -24mm; width: 210mm; text-align: center; font-family: 'DejaVu Serif', serif; font-style: italic; font-weight: bold; font-size: 11pt; color: #222; }
</style>
<div class="lf-head">
    @if($logo ?? null)<img src="{{ $logo }}" alt=""><br>@endif
    <div class="lf-name">{{ mb_strtoupper($lh['line1']) }}@if($lh['line2'])<br>{{ mb_strtoupper($lh['line2']) }}@endif</div>
    @if($lh['address'])<div class="lf-addr">{{ $lh['address'] }}</div>@endif
    @if($lh['email'] || $lh['phone'])<div class="lf-contact">@if($lh['email'])email: {{ $lh['email'] }}@endif @if($lh['phone']) GSM: {{ $lh['phone'] }}@endif</div>@endif
</div>
<div class="lf-frame"></div>
<div class="lf-frame-in"></div>
@if($band ?? null)<div class="lf-band"><span>{{ $band }}</span></div>@endif
@if($lh['slogan'])<div class="lf-slogan">“{{ $lh['slogan'] }}”</div>@endif
