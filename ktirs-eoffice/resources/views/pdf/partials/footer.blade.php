<div class="footer">
    <table><tr>
        <td>
            {{ $org['short'] }} e-Office · {{ $document->reference }}@if($version) · signed version {{ $version }}@endif<br>
            @if($code)
                Verification code: <strong>{{ $code }}</strong><br>
                Check at {{ $verifyUrl }}
            @else
                Unsigned working copy printed {{ now()->format('j M Y, H:i') }} — not valid for official use.
            @endif
        </td>
        @if($qr)<td class="r" style="width: 20mm;"><img src="{{ $qr }}" style="height: 17mm;" alt=""></td>@endif
    </tr></table>
</div>

@unless($code)<div class="watermark">UNSIGNED COPY</div>@endunless
