{{-- Back of the portrait staff ID card. --}}
@php $d = $i['d']; $card = $i['card']; @endphp
<div class="idc">
    <img class="band" style="top: 0; height: 17mm" src="{{ $design['band_top'] }}" alt="">
    @if($logo)<div class="logo" style="top: 3.2mm"><img src="{{ $logo }}" alt=""></div>@endif
    <div class="head" style="top: 3.4mm">
        <div class="org" style="font-size: 5.8pt; margin-top: 0">{{ $org['name'] }}</div>
        @if($design['heading'])<div class="sub">{{ $design['heading'] }}</div>@endif
    </div>
    <div class="pill" style="top: 5.6mm">REVERSE</div>

    <div class="sect" style="top: 19.4mm">
        <h4>Important information</h4>
        <p>{{ $design['terms'] }}</p>
    </div>
    <div class="rule" style="top: 28.4mm"></div>
    <div class="sect" style="top: 29.6mm">
        <h4>Staff &amp; emergency information</h4>
        <table>
            <tr><td>Staff ID</td><td class="v">{{ $d['staff_number'] ?? '—' }}</td></tr>
            <tr><td>Emergency contact</td><td class="v">{{ $d['emergency_name'] ?? 'Not recorded' }}</td></tr>
            <tr><td>Emergency phone</td><td class="v">{{ $d['emergency_phone'] ?? 'Not recorded' }}</td></tr>
        </table>
    </div>

    <div class="qrbox">
        <img src="{{ $i['qr'] }}" alt="">
        <div class="t">
            @if($i['preview'])
                <strong>NOT YET ISSUED</strong>
                <span>The code is checked once the card is printed.</span>
            @else
                <strong>SCAN TO VERIFY</strong>
                <span class="code">{{ $card->verification_code }}</span>
                <span>Issued {{ $card->issued_on?->format('d/m/Y') }} · valid until {{ $card->expires_on?->format('d/m/Y') }}</span>
            @endif
        </div>
    </div>

    <img class="band" style="top: 63mm; height: 22.6mm" src="{{ $design['band_back'] }}" alt="">
    <div class="addr">{{ $org['name'] }}{{ $org['address'] ? ', '.$org['address'] : '' }}@if($org['phone']) · {{ $org['phone'] }}@endif</div>
    <div class="addr-rule"></div>
    <div class="sig">
        @if($design['signature'])
            <div class="box"><img src="{{ $design['signature'] }}" alt=""></div>
        @else
            <em>Signature not configured</em>
        @endif
    </div>
    <div class="signer">
        <strong>{{ $design['signatory'] ?: '—' }}</strong>
        <span>{{ $design['signatory_title'] }}</span>
        <small>AUTHORIZED SIGNATURE</small>
    </div>
</div>
