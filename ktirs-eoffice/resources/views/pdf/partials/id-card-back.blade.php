@php $card = $i['card']; @endphp
<div class="card">
    <div class="back">
        <img class="qr" src="{{ $i['qr'] }}" alt="">
        <div class="no">Scan to check<br>{{ $card->verification_code }}</div>
        <div class="text">
            <strong>This card is the property of the {{ $org['name'] }}.</strong>
            It identifies the holder as a member of staff and must be shown on request. It is not transferable.
            <br><br>If found, please return it to the nearest office of the Service{{ $org['address'] ? ' or to: '.$org['address'] : '' }}.
            @if($org['phone'])<br>Phone: {{ $org['phone'] }}@endif
        </div>
        <div class="sign">______________________<br>For: Executive Chairman<br>Issued {{ $card->issued_on?->format('d/m/Y') }}</div>
    </div>
    <div class="foot">{{ $org['website'] ?: $org['short'] }}</div>
</div>
