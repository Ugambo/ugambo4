@php
    use App\Enums\DocumentType;
    $meta = $document->meta ?? [];
    $date = ($document->sent_at ?? $document->created_at)->format('j F Y');
    $through = $document->plannedRoute()->slice(0, -1);
    $money = fn ($v) => $v !== null ? number_format((float) $v, 2) : '';
    $qty = fn ($v) => $v !== null ? rtrim(rtrim(number_format((float) $v, 2), '0'), '.') : '';
    $trail = $document->movements->filter(fn ($m) => $m->minute || $m->action->transfersHolder() || in_array($m->action->value, ['approved', 'rejected', 'noted', 'closed'], true));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $document->reference }}</title>
<style>
    @page { margin: 22mm 18mm 28mm 18mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5pt; color: #111; line-height: 1.45; }
    .footer { position: fixed; bottom: -20mm; left: 0; right: 0; height: 18mm; font-size: 7.5pt; color: #555; border-top: 0.5pt solid #999; padding-top: 2mm; }
    .footer td { vertical-align: top; }
    .watermark { position: fixed; top: 95mm; left: 0; right: 0; text-align: center; font-size: 54pt; color: #e5e7eb; transform: rotate(-30deg); z-index: -1; }
    .conf { text-align: center; font-weight: bold; color: #b91c1c; letter-spacing: 3pt; font-size: 9pt; margin-bottom: 2mm; }
    .letterhead { text-align: center; border-bottom: 2pt solid #14532d; padding-bottom: 3mm; margin-bottom: 4mm; }
    .letterhead img { height: 20mm; }
    .org { font-size: 13pt; font-weight: bold; color: #14532d; letter-spacing: 0.5pt; margin-top: 1mm; }
    .small { font-size: 8.5pt; color: #444; }
    .title { text-align: center; font-weight: bold; letter-spacing: 3pt; font-size: 12pt; margin: 3mm 0 4mm; }
    table { border-collapse: collapse; width: 100%; }
    .head td { padding: 0.8mm 0; vertical-align: top; }
    .head td.k { width: 26mm; color: #555; }
    .subject { font-weight: bold; text-transform: uppercase; }
    .box { background: #fdf8e8; border: 0.5pt solid #e7d9a8; padding: 2.5mm 3mm; margin: 3mm 0; }
    .items th { background: #f3f4f6; font-size: 8.5pt; text-align: left; padding: 1.5mm; border-bottom: 0.8pt solid #999; }
    .items td { padding: 1.5mm; border-bottom: 0.4pt solid #ddd; font-size: 9.5pt; }
    .r { text-align: right; }
    .body { margin: 4mm 0; }
    .body p, .body div { margin: 0 0 2.5mm; }
    .sigs td { vertical-align: bottom; padding: 2mm 3mm 0 0; width: 50%; }
    .sig-img { height: 16mm; max-width: 60mm; }
    .sig-line { border-top: 0.5pt solid #333; padding-top: 1mm; font-size: 9pt; }
    .stamp-wrap { position: relative; }
    .stamp { position: absolute; left: 30mm; top: -6mm; height: 28mm; opacity: 0.85; }
    .stamp-box { position: absolute; left: 32mm; top: -4mm; border: 2pt solid #1d4ed8; color: #1d4ed8; border-radius: 4mm; padding: 1.5mm 3mm; font-size: 7.5pt; font-weight: bold; text-align: center; opacity: 0.8; }
    h3 { font-size: 10pt; margin: 6mm 0 2mm; border-bottom: 0.5pt solid #999; padding-bottom: 1mm; }
    .trail td { font-size: 8.5pt; padding: 1.2mm 1mm; border-bottom: 0.3pt solid #e5e7eb; vertical-align: top; }
    .trail td.when { width: 34mm; color: #555; }
    .status { font-weight: bold; }
</style>
</head>
<body>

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

@if($document->is_confidential)<div class="conf">CONFIDENTIAL</div>@endif

<div class="letterhead">
    @if($logo)<img src="{{ $logo }}" alt="">@endif
    <div class="org">{{ strtoupper($org['name']) }}</div>
    @if($org['address'])<div class="small">{{ $org['address'] }}</div>@endif
    <div class="small">{{ collect([$org['phone'], $org['email'], $org['website']])->filter()->join(' · ') }}</div>
    @if($document->directorate)<div class="small" style="margin-top: 1mm;"><strong>{{ $document->directorate->name }}</strong>@if($document->department) · {{ $document->department->name }}@endif</div>@endif
</div>

<div class="title">{{ strtoupper($document->type->label()) }}</div>

<table class="head">
    <tr><td class="k">Ref.</td><td><strong>{{ $document->reference }}</strong></td></tr>
    <tr><td class="k">Date</td><td>{{ $date }}</td></tr>
    <tr><td class="k">From</td><td>{{ $document->creator->name }}, {{ $document->creator->designation ?: $document->creator->rank->label() }}</td></tr>
    @if($document->addressedTo)<tr><td class="k">To</td><td>{{ $document->addressedTo->name }}, {{ $document->addressedTo->designation ?: $document->addressedTo->rank->label() }}</td></tr>@endif
    @if($through->isNotEmpty())<tr><td class="k">Through</td><td>{{ $through->map(fn ($u) => $u->name.' ('.($u->designation ?: $u->rank->label()).')')->join('; ') }}</td></tr>@endif
    @if($document->ccUsers->isNotEmpty())<tr><td class="k">Copy</td><td>{{ $document->ccUsers->pluck('name')->join(', ') }}</td></tr>@endif
    @if($document->related)<tr><td class="k">Refers to</td><td>{{ $document->related->reference }}</td></tr>@endif
    <tr><td class="k">Subject</td><td class="subject">{{ $document->subject }}</td></tr>
</table>

@if($document->type === DocumentType::Voucher)
    <div class="box">
        <table>
            <tr><td style="width:50%"><span class="small">Payee</span><br><strong>{{ $meta['payee_name'] ?? '—' }}</strong></td>
                <td><span class="small">Budget head</span><br>{{ $meta['budget_head'] ?? '—' }}</td></tr>
            <tr><td><span class="small">Bank</span><br>{{ $meta['payee_bank'] ?? '—' }}</td>
                <td><span class="small">Account number</span><br>{{ $meta['payee_account'] ?? '—' }}</td></tr>
        </table>
    </div>
@elseif($document->type === DocumentType::StoreRequisition)
    <div class="box">Store: <strong>{{ $meta['store'] ?? '—' }}</strong>
        @if(! empty($meta['needed_by'])) &nbsp;·&nbsp; Needed by: <strong>{{ \Illuminate\Support\Carbon::parse($meta['needed_by'])->format('j M Y') }}</strong>@endif</div>
@elseif($document->type === DocumentType::LeaveApplication)
    @php
        $leaveType = \App\Models\LeaveType::find($meta['leave_type_id'] ?? 0);
        $relief = ! empty($meta['relief_user_id']) ? \App\Models\User::find($meta['relief_user_id']) : null;
        $pd = fn ($k) => ! empty($meta[$k]) ? \Illuminate\Support\Carbon::parse($meta[$k])->format('D j M Y') : '—';
    @endphp
    <div class="box">
        <table>
            <tr><td style="width:50%"><span class="small">Leave applied for</span><br><strong>{{ $leaveType?->name ?? '—' }}</strong></td>
                <td><span class="small">Relief officer</span><br>{{ $relief?->name ?? '—' }}</td></tr>
            <tr><td><span class="small">From</span><br>{{ $pd('start_date') }}</td><td><span class="small">To</span><br>{{ $pd('end_date') }}</td></tr>
            @if(! empty($meta['contact_address']) || ! empty($meta['contact_phone']))
                <tr><td colspan="2"><span class="small">Contact while away</span><br>{{ collect([$meta['contact_address'] ?? null, $meta['contact_phone'] ?? null])->filter()->join(' · ') }}</td></tr>
            @endif
        </table>
    </div>
@elseif($document->type === DocumentType::HrRequest)
    <div class="box">Request: <strong>{{ \App\Http\Controllers\DocumentController::HR_REQUEST_KINDS[$meta['request_kind'] ?? ''] ?? '—' }}</strong>
        @if(! empty($meta['period_from'])) &nbsp;·&nbsp; {{ \Illuminate\Support\Carbon::parse($meta['period_from'])->format('j M Y') }}@if(! empty($meta['period_to'])) – {{ \Illuminate\Support\Carbon::parse($meta['period_to'])->format('j M Y') }}@endif @endif</div>
@elseif($document->type === DocumentType::Report && (! empty($meta['period_from']) || ! empty($meta['period_to'])))
    <div class="box">Reporting period:
        <strong>{{ ! empty($meta['period_from']) ? \Illuminate\Support\Carbon::parse($meta['period_from'])->format('j M Y') : '…' }}
        – {{ ! empty($meta['period_to']) ? \Illuminate\Support\Carbon::parse($meta['period_to'])->format('j M Y') : '…' }}</strong></div>
@endif

@if($document->type->hasItems() && $document->items->isNotEmpty())
    <table class="items" style="margin: 3mm 0;">
        <thead><tr>
            <th style="width: 8mm;">#</th>
            @unless($document->type->hasAmounts())<th style="width: 20mm;">Code</th>@endunless
            <th>Description</th>
            @unless($document->type->hasAmounts())<th style="width: 18mm;">Unit</th>@endunless
            <th class="r" style="width: 18mm;">Qty</th>
            @if($document->type->hasAmounts())<th class="r" style="width: 28mm;">Unit price (₦)</th><th class="r" style="width: 30mm;">Amount (₦)</th>@endif
        </tr></thead>
        <tbody>
        @foreach($document->items as $item)
            <tr>
                <td>{{ $item->line_no }}</td>
                @unless($document->type->hasAmounts())<td>{{ $item->item_code }}</td>@endunless
                <td>{{ $item->description }}</td>
                @unless($document->type->hasAmounts())<td>{{ $item->unit }}</td>@endunless
                <td class="r">{{ $qty($item->quantity) }}</td>
                @if($document->type->hasAmounts())<td class="r">{{ $money($item->unit_price) }}</td><td class="r">{{ $money($item->amount) }}</td>@endif
            </tr>
        @endforeach
        @if($document->type->hasAmounts())
            <tr><td colspan="4" class="r"><strong>Total</strong></td><td class="r"><strong>₦{{ $money($document->total_amount) }}</strong></td></tr>
        @endif
        </tbody>
    </table>
@endif

@if($document->body)<div class="body">{!! $document->body !!}</div>@endif

@php $authorSig = $document->signatures->firstWhere('kind', 'author'); @endphp
<div style="margin-top: 5mm;">
    @if($authorSig && ($img = $signatureImages[$authorSig->id] ?? null))<img class="sig-img" src="{{ $img }}" alt=""><br>@endif
    <strong>{{ $document->creator->name }}</strong><br>
    <span class="small">{{ $document->creator->designation ?: $document->creator->rank->label() }}</span>
</div>

@if($document->type === DocumentType::LeaveApplication && ($granted = \App\Models\LeaveRecord::where('document_id', $document->id)->with('type')->latest('id')->first()))
    <div class="box" style="border: 1.5px solid #14532d; margin-top: 4mm;">
        <strong>{{ $granted->status === 'granted' ? 'LEAVE GRANTED' : 'LEAVE CANCELLED' }}</strong><br>
        {{ $granted->type->name }}: <strong>{{ $granted->days }} {{ $granted->type->working_days ? 'working' : 'calendar' }} day(s)</strong>,
        from {{ $granted->start_date->format('D j M Y') }} to {{ $granted->end_date->format('D j M Y') }}.
        Resume duty on <strong>{{ $granted->resumption_date->format('l j F Y') }}</strong>.
        @if($granted->note)<br><span class="small">{{ $granted->note }}</span>@endif
    </div>
@endif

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

</body>
</html>
