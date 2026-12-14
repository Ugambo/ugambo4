@php $d = $i['d']; $card = $i['card']; @endphp
<div class="card">
    <div class="band">
        @if($logo)<img src="{{ $logo }}" alt="">@endif
        <div class="org">{{ $org['name'] }}</div>
        <div class="sub">STAFF IDENTITY CARD</div>
    </div>
    @if($i['photo'])<img class="photo" src="{{ $i['photo'] }}" alt="">@else<div class="nophoto">No photo</div>@endif
    <div class="info">
        <div class="name">{{ $d['name'] ?? $card->staff?->displayName() }}</div>
        <div class="k">Designation</div><div>{{ $d['designation'] ?? '' }}</div>
        <div class="k">Department</div><div>{{ $d['department'] ?? '' }}</div>
        <div class="k">Staff number</div><div><strong>{{ $d['staff_number'] ?? '' }}</strong></div>
        <div class="k">Valid until</div><div><strong>{{ $card->expires_on?->format('d/m/Y') }}</strong></div>
    </div>
    <div class="foot">{{ $card->number }}</div>
</div>
