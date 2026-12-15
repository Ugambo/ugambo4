{{-- Front of the portrait staff ID card. $i is IdCardDesign::item(), $org, $logo, $design from IdCardDesign::context(). --}}
@php
    $d = $i['d']; $card = $i['card'];
    $deptUnit = trim(($d['department'] ?? '').(($d['unit'] ?? null) ? ' / '.$d['unit'] : ''), ' /') ?: '—';
@endphp
<div class="idc">
    <img class="band" style="top: 0; height: 19mm" src="{{ $design['band_top'] }}" alt="">
    @if($logo)<div class="logo"><img src="{{ $logo }}" alt=""></div>@endif
    <div class="head">
        <div class="k1">OFFICIAL STAFF IDENTIFICATION</div>
        <div class="org">{{ $org['name'] }}</div>
        @if($design['heading'])<div class="sub">{{ $design['heading'] }}</div>@endif
    </div>
    <div class="pill">STAFF ID</div>

    <div class="photo">
        @if($i['photo'])
            <img class="pic" src="{{ $i['photo'] }}" alt="">
        @else
            <div class="ini"><img src="{{ $design['photo_bg'] }}" alt=""><span>{{ $i['initials'] }}</span></div>
        @endif
    </div>

    <div class="mid">
        <div class="name">{{ $d['name'] ?? $card->staff?->displayName() }}</div>
        <div class="role">{{ $d['designation'] ?? '' }}</div>
        <div class="sid">STAFF ID NUMBER <strong>{{ $d['staff_number'] ?? '—' }}</strong></div>
        <table class="facts">
            <tr><td class="l">Directorate</td><td class="v{{ mb_strlen((string) ($d['directorate'] ?? '')) > 34 ? ' small' : '' }}">{{ $d['directorate'] ?? '—' }}</td></tr>
            <tr><td class="l">Department / Unit</td><td class="v{{ mb_strlen($deptUnit) > 34 ? ' small' : '' }}">{{ $deptUnit }}</td></tr>
            <tr><td class="l">Employment date</td><td class="v">{{ $d['employed_on'] ?? '—' }}</td></tr>
            <tr><td class="l">Expiry date</td><td class="v">{{ $card->expires_on?->format('d/m/Y') ?? '—' }}</td></tr>
            <tr><td class="l">Blood group</td><td class="v">{{ $d['blood_group'] ?? 'Not recorded' }}</td></tr>
        </table>
    </div>

    <img class="band" style="top: 77mm; height: 8.6mm" src="{{ $design['band_foot'] }}" alt="">
    <div class="foot-l"><strong>OFFICIAL STAFF IDENTIFICATION</strong><span>{{ $org['website'] ?: $org['email'] }}</span></div>
    <div class="foot-r"><span>CARD NUMBER</span><strong>{{ $card->number ?? 'NOT ISSUED' }}</strong></div>
</div>
