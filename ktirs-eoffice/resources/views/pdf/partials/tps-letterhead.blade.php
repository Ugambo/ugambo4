<div class="head">
    @if($logo)<img src="{{ $logo }}" alt=""><br>@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    <div class="contact">{{ $org['address'] }}@if($org['phone']) · {{ $org['phone'] }}@endif @if($org['email']) · {{ $org['email'] }}@endif</div>
</div>
