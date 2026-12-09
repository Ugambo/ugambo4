{{-- The e-Office record of a document: approval signatures, the minute trail and the status at printing. --}}
@php
    $trail = $document->movements->filter(fn ($m) => $m->minute || $m->action->transfersHolder() || in_array($m->action->value, ['approved', 'rejected', 'noted', 'closed'], true));
@endphp
@php $approvals = $document->signatures->whereIn('kind', ['approval', 'hr'])->values(); @endphp
@if($approvals->isNotEmpty())
    {{-- Keep the heading on the same page as the signatures. --}}
    <div style="page-break-inside: avoid;">
    <h3>Approval</h3>
    <table class="sigs">
        @foreach($approvals->chunk(2) as $row)
            <tr>
                @foreach($row as $sig)
                    <td>
                        <div class="stamp-wrap">
                            @if($img = $signatureImages[$sig->id] ?? null)<img class="sig-img" src="{{ $img }}" alt="">@else<div style="height: 16mm;"></div>@endif
                            @if($sig->with_stamp)
                                @if($stamp)<img class="stamp" src="{{ $stamp }}" alt="">
                                @else<div class="stamp-box">{{ strtoupper($org['short']) }}<br>APPROVED<br>{{ $sig->signed_at->format('d/m/Y') }}</div>@endif
                            @endif
                        </div>
                        <div class="sig-line">
                            <strong>{{ $sig->signer_name }}</strong><br>
                            {{ $sig->signer_designation }}<br>
                            <span class="small">{{ $sig->label() }} · {{ $sig->signed_at->format('j M Y, H:i') }}</span>
                        </div>
                    </td>
                @endforeach
                @if($row->count() === 1)<td></td>@endif
            </tr>
        @endforeach
    </table>
    </div>
@endif

@if($trail->isNotEmpty())
    <h3>Minute trail</h3>
    <table class="trail">
        @foreach($trail as $m)
            <tr>
                <td class="when">{{ $m->created_at->format('j M Y, H:i') }}</td>
                <td>
                    <strong>{{ $m->actorLabel() }}</strong> — {{ $m->action->label() }}@if($m->to) to {{ $m->to->name }}@endif
                    @if($m->minute)<br><em>"{{ $m->minute }}"</em>@endif
                </td>
            </tr>
        @endforeach
    </table>
@endif

<p class="small" style="margin-top: 4mm;">
    Status at printing: <span class="status">{{ $document->status->label() }}</span>@if($document->isFinallyApproved()) (final approval by {{ $document->finalApprover->name }})@endif.
    @if($code) This document was signed electronically in the {{ $org['short'] }} e-Office. Scan the QR code or enter the verification code to confirm it is genuine and unaltered.@endif
</p>

