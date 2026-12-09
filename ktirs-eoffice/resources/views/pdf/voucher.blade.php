@php
    use App\Enums\PaymentMethod;
    use App\Models\Directorate;
    use App\Models\Setting;
    use App\Support\AmountInWords;
    use App\Support\Letterhead;
    $meta = $document->meta ?? [];
    $lh = Letterhead::org();
    $date = $document->sent_at ?? $document->created_at;
    $total = (float) $document->total_amount;
    $naira = fn ($v) => number_format(floor((float) $v));
    $kobo = fn ($v) => str_pad((string) ((int) round((float) $v * 100) % 100), 2, '0', STR_PAD_LEFT);

    // A row of boxes with a code's digits in them, as on the form
    $boxes = function (?string $value, int $count, string $width = '4.3mm') {
        $chars = preg_split('//u', (string) $value, -1, PREG_SPLIT_NO_EMPTY);
        $cells = '';
        for ($i = 0; $i < $count; $i++) {
            $cells .= '<td style="width: '.$width.';">'.e($chars[$i] ?? '').'</td>';
        }

        return '<table class="boxes"><tr>'.$cells.'</tr></table>';
    };

    // Voucher number: the unit, year and serial of the reference (KTIRS/AGSD/PV/2026/0001 → AGSD | 2026 | 0001)
    $refParts = explode('/', (string) $document->reference);
    $voucherNo = count($refParts) >= 5 ? [$refParts[1], $refParts[3], $refParts[4]] : array_pad(array_slice($refParts, -3), 3, '');

    // The officers named on the form, from the voucher's own trail in the e-Office
    $signatureBy = fn ($userId) => $userId ? $document->signatures->where('user_id', $userId)->whereIn('kind', ['approval', 'author'])->last() : null;
    $prepared = ['user' => $document->creator, 'sig' => $document->signatures->firstWhere('kind', 'author'), 'at' => $date];
    $checkMove = $document->movements->first(function ($m) use ($document) {
        $actor = $m->acted_by_id ?? $m->from_user_id;

        return $actor && $actor !== $document->created_by && in_array($m->action->value, ['forwarded', 'approved', 'noted', 'sent'], true);
    });
    $checkUser = $checkMove ? ($checkMove->actedBy ?? $checkMove->from) : null;
    $checked = ['user' => $checkUser, 'sig' => $signatureBy($checkUser?->id), 'at' => $checkMove?->created_at];
    $financeHead = Directorate::where('abbreviation', config('eoffice.finance_department', 'FAD'))->first()?->head;
    $financeSig = $signatureBy($financeHead?->id);
    $accounting = ['user' => $financeHead, 'sig' => $financeSig, 'at' => $financeSig?->signed_at];
    $finalSig = $document->signatures->firstWhere('is_final', true);
    $officer = ['user' => $document->finalApprover, 'sig' => $finalSig, 'at' => $document->approved_at];
    $sigImg = fn ($s) => $s ? ($signatureImages[$s->id] ?? null) : null;

    $payment = $document->payments->whereNull('reversed_at')->last();
    $chequeNo = $payment ? $payment->transaction_reference.($payment->method !== PaymentMethod::Cheque ? ' ('.$payment->method->label().')' : '') : null;
    $codes = [
        ['Voucher Number', null, 3],
        ['Day/Month/Year', null, 3],
        ['Administrative Sector Code', Setting::get('voucher_admin_code'), 12],
        ['Economic Sector Code', $document->budgetLine?->code, 8],
        ['Social Sector Code', Setting::get('voucher_social_code'), 8],
        ['Law & Justice Sector Code', Setting::get('voucher_law_code'), 8],
        ['Fund Code', Setting::get('voucher_fund_code'), 5],
        ['Functional Code', Setting::get('voucher_functional_code'), 5],
        ['Program Code', Setting::get('voucher_program_code'), 12],
        ['Program Code', Setting::get('voucher_program_code_2'), 8],
    ];
    $blankRows = max(0, 4 - $document->items->count());
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $document->reference }}</title>
@include('pdf.partials.styles')
<style>
    @page { margin: 9mm 11mm 15mm 11mm; }
    body { font-family: 'DejaVu Serif', serif; font-size: 9pt; line-height: 1.3; }
    table { border-collapse: collapse; }
    .ktt { text-align: right; font-family: 'DejaVu Sans', sans-serif; font-weight: bold; font-size: 10pt; }
    .vh { text-align: center; line-height: 1.25; }
    .vh .l1 { font-weight: bold; font-size: 13pt; letter-spacing: 1pt; }
    .vh .l2 { font-weight: bold; font-size: 11pt; }
    .vh .l3 { font-weight: bold; font-size: 12pt; letter-spacing: 2pt; text-decoration: underline; }
    .payee { border: 1pt solid #111; padding: 1.5mm 2mm; margin-bottom: 2mm; }
    .payee td { padding: 0.5mm 0; vertical-align: bottom; }
    .fill { border-bottom: 0.6pt dotted #333; font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; padding: 0 1mm; }
    .lines td { padding: 1mm 0 0; vertical-align: bottom; white-space: nowrap; }
    .lines td.fill, .payee td.fill { padding-left: 1.5mm; }
    .grid { width: 100%; }
    .grid th { border: 0.8pt solid #111; font-size: 8pt; padding: 1mm; text-align: center; background: #f3f3f3; }
    .grid td { border-left: 0.8pt solid #111; border-right: 0.8pt solid #111; padding: 1mm 1.2mm; font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; vertical-align: top; }
    .grid tr.blank td { height: 4mm; padding: 0; }
    .grid tr.total td { border: 0.8pt solid #111; font-weight: bold; }
    .words { border: 0.8pt solid #111; border-top: 0; padding: 1.5mm 2mm; font-family: 'DejaVu Sans', sans-serif; font-weight: bold; font-size: 8.5pt; }
    .cert { text-align: justify; margin: 1.5mm 0 0.5mm; font-size: 8.3pt; line-height: 1.25; }
    .who { font-weight: bold; font-size: 8.5pt; margin-top: 1.5mm; }
    .sigimg { height: 8mm; max-width: 34mm; vertical-align: bottom; }
    .boxes td { border: 0.8pt solid #111; height: 5mm; text-align: center; font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; font-weight: bold; padding: 0; }
    .codes .lab { font-size: 7.5pt; font-weight: bold; padding: 1.8mm 0 0.5mm; }
    .vfoot { position: fixed; bottom: -11mm; left: 0; right: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 6.5pt; color: #555; border-top: 0.4pt solid #999; padding-top: 1mm; }
</style>
</head>
<body>

<div class="vfoot"><table style="width: 100%;"><tr>
    <td>{{ $lh['short'] }} e-Office · {{ $document->reference }}@if($version) · signed version {{ $version }}@endif ·
        @if($code)Verification code: <strong>{{ $code }}</strong> · check at {{ $verifyUrl }}@else Unsigned working copy printed {{ now()->format('j M Y, H:i') }}: not valid for payment.@endif</td>
    @if($qr)<td style="width: 12mm; text-align: right;"><img src="{{ $qr }}" style="height: 10mm;" alt=""></td>@endif
</tr></table></div>
@unless($code)<div class="watermark">UNSIGNED COPY</div>@endunless

<div class="ktt" style="height: 0;">KTT 44</div>
<div class="vh">
    @if($logo)<img src="{{ $logo }}" alt="" style="height: 14mm;"><br>@endif
    <div class="l1">KATSINA</div>
    <div class="l2">MINISTERIAL/DEPARTMENTAL PAYMENT VOUCHER</div>
    <div class="l3">PAYMENT VOUCHER</div>
</div>

<table style="width: 100%; margin-top: 2mm;">
<tr>
{{-- Left: payee, details, amount, certificates and receipt --}}
<td style="width: 128mm; vertical-align: top; padding-right: 4mm;">
    <div class="payee">
        <table style="width: 100%;">
            <tr><td style="width: 33mm; vertical-align: top;">Ministry/Department:</td><td class="fill">{{ $lh['name'] }}@if($document->directorate), {{ Letterhead::unitName($document->directorate) }}@endif</td></tr>
            <tr><td>Payee:</td><td class="fill" style="font-weight: bold;">{{ $meta['payee_name'] ?? '' }}</td></tr>
            <tr><td>Purpose:</td><td class="fill">{{ $document->subject }}</td></tr>
        </table>
    </div>

    <table class="grid">
        <thead><tr>
            <th rowspan="2" style="width: 17mm;">Date</th>
            <th rowspan="2">Detailed description of service</th>
            <th rowspan="2" style="width: 24mm;">Rate</th>
            <th colspan="2">Amount</th>
        </tr><tr><th style="width: 20mm;">₦</th><th style="width: 7mm;">k</th></tr></thead>
        <tbody>
        @foreach($document->items as $i => $item)
            <tr>
                <td>@if($i === 0){{ $date->format('d/m/Y') }}@endif</td>
                <td>{{ $item->description }}</td>
                <td style="text-align: right;">@if($item->unit_price !== null){{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }} × {{ number_format((float) $item->unit_price, 2) }}@endif</td>
                <td style="text-align: right;">{{ $naira($item->amount) }}</td>
                <td style="text-align: center;">{{ $kobo($item->amount) }}</td>
            </tr>
        @endforeach
        @for($i = 0; $i < $blankRows; $i++)<tr class="blank"><td></td><td></td><td></td><td></td><td></td></tr>@endfor
        <tr class="total"><td colspan="3" style="text-align: right;">TOTAL</td><td style="text-align: right;">{{ $naira($total) }}</td><td style="text-align: center;">{{ $kobo($total) }}</td></tr>
        </tbody>
    </table>
    <div class="words">Amount in words: {{ AmountInWords::naira($total) }}</div>

    <div class="cert">We certify that the details above are in accordance with the relevant contract, regulations or other authority under which the Service/Goods were provided/purchased.</div>

    @foreach([['Officer who prepared voucher', $prepared], ['Officer who checked voucher', $checked]] as [$label, $o])
        <div class="who">{{ $label }}</div>
        <table class="lines" style="width: 100%;"><tr>
            <td style="width: 16mm;">Signature</td>
            <td class="fill" style="width: 38mm;">@if($img = $sigImg($o['sig']))<img class="sigimg" src="{{ $img }}" alt="">@endif</td>
            <td style="width: 32mm; padding-left: 2mm;">Name (in block letters)</td>
            <td class="fill">{{ $o['user'] ? mb_strtoupper($o['user']->name) : '' }}</td>
        </tr></table>
    @endforeach

    <div class="cert" style="margin-top: 2mm;">We certify that the Service/Goods have been duly performed/received, that financial authority RIB
        <span class="fill">{{ $document->budgetLine?->code ?: str_repeat(' ', 12) }}</span> is held to incur this expenditure and that the relevant D.V.E. account entries have been made:</div>

    @foreach([['Accounting in charge', $accounting], ['Accounting officer', $officer]] as [$role, $o])
        <table class="lines" style="width: 100%; margin-top: 1mm;"><tr>
            <td style="width: 16mm;">Signature</td>
            <td class="fill" style="width: 34mm;">@if($img = $sigImg($o['sig']))<img class="sigimg" src="{{ $img }}" alt="">@endif</td>
            <td style="width: 7mm; padding-left: 1mm;">For</td>
            <td class="fill" style="font-size: 7.5pt;">({{ $role }})</td>
        </tr></table>
        <table class="lines" style="width: 100%;"><tr>
            <td style="width: 11mm;">Name</td>
            <td class="fill">{{ $o['user'] ? mb_strtoupper($o['user']->name) : '' }}</td>
            <td style="width: 10mm; padding-left: 2mm;">Date</td>
            <td class="fill" style="width: 30mm;">{{ $o['at'] ? Letterhead::date($o['at']) : '' }}</td>
        </tr></table>
    @endforeach

    <table class="lines" style="width: 100%; margin-top: 2mm;">
        <tr><td style="width: 18mm;">Cheque No.</td><td class="fill">{{ $chequeNo }}</td>
            <td style="width: 21mm; padding-left: 2mm;">Account No.</td><td class="fill" style="width: 34mm;">{{ $payment?->payee_account ?? $meta['payee_account'] ?? '' }}</td></tr>
    </table>
    <table class="lines" style="width: 100%;">
        <tr><td style="width: 23mm;">Account Name</td><td class="fill">{{ $payment?->payee_name ?? $meta['payee_name'] ?? '' }}</td>
            <td style="width: 19mm; padding-left: 2mm;">Bank Name</td><td class="fill" style="width: 34mm;">{{ $payment?->payee_bank ?? $meta['payee_bank'] ?? '' }}</td></tr>
    </table>
    <table class="lines" style="width: 100%;">
        <tr><td style="width: 30mm;">Received the sum of</td><td class="fill" style="width: 32mm;">{{ $payment ? number_format(floor((float) $payment->net_amount)) : '' }}</td>
            <td style="width: 21mm; padding-left: 1mm;">Naira and</td><td class="fill" style="width: 12mm;">{{ $payment ? $kobo($payment->net_amount) : '' }}</td>
            <td style="padding-left: 1mm;">kobo in full settlement of the above.</td></tr>
    </table>
    <table class="lines" style="width: 100%;">
        <tr><td style="width: 34mm;">Signature of payee</td><td class="fill"></td><td style="width: 10mm; padding-left: 2mm;">Date</td><td class="fill" style="width: 30mm;">{{ $payment?->paid_on ? Letterhead::date($payment->paid_on) : '' }}</td></tr>
    </table>
</td>

{{-- Right: the boxes for the voucher number, date and classification codes --}}
<td style="vertical-align: top;">
    <table class="codes" style="width: 100%;">
        <tr><td class="lab" style="padding-top: 0;">Voucher Number</td></tr>
        <tr><td><table class="boxes" style="width: 100%;"><tr>@foreach($voucherNo as $part)<td style="font-size: 7.5pt;">{{ $part }}</td>@endforeach</tr></table></td></tr>
        <tr><td class="lab">Day/Month/Year</td></tr>
        <tr><td><table class="boxes" style="width: 100%;"><tr><td>{{ $date->format('d') }}</td><td>{{ $date->format('m') }}</td><td>{{ $date->format('y') }}</td></tr></table></td></tr>
        @foreach(array_slice($codes, 2) as [$label, $value, $count])
            <tr><td class="lab">{{ $label }}</td></tr>
            <tr><td>{!! $boxes($value, $count) !!}</td></tr>
        @endforeach
        <tr><td class="lab" style="padding-top: 6mm;">Date received in Treasury</td></tr>
        <tr><td class="fill" style="height: 6mm;"></td></tr>
        <tr><td class="lab" style="padding-top: 4mm;">Checked and passed at</td></tr>
        <tr><td class="fill" style="height: 6mm;">{{ $payment ? Letterhead::date($payment->paid_on) : '' }}</td></tr>
    </table>
</td>
</tr>
</table>

{{-- Page 2: the voucher's record in the e-Office --}}
<div style="page-break-before: always;"></div>
<div style="font-family: 'DejaVu Sans', sans-serif; font-size: 10pt;">
    @include('pdf.partials.ktirs-head', ['logo' => $logo, 'band' => Letterhead::band($document->directorate, $document->creator)])
    <div class="title">E-OFFICE RECORD OF PAYMENT VOUCHER</div>
    <table class="head">
        <tr><td class="k">Ref.</td><td><strong>{{ $document->reference }}</strong></td></tr>
        <tr><td class="k">Subject</td><td class="subject">{{ $document->subject }}</td></tr>
        <tr><td class="k">Payee</td><td>{{ $meta['payee_name'] ?? '—' }}@if(! empty($meta['payee_bank'])) · {{ $meta['payee_bank'] }}@endif @if(! empty($meta['payee_account'])) · {{ $meta['payee_account'] }}@endif</td></tr>
        <tr><td class="k">Budget line</td><td>{{ $document->budgetLine ? $document->budgetLine->code.' '.$document->budgetLine->name : ($meta['budget_head'] ?? '—') }}</td></tr>
        <tr><td class="k">Amount</td><td><strong>₦{{ number_format($total, 2) }}</strong></td></tr>
        @if($document->file)<tr><td class="k">File</td><td>{{ $document->file->file_number }}</td></tr>@endif
    </table>
    @if($document->body)<div class="body">{!! $document->body !!}</div>@endif
    @if($document->payments->isNotEmpty())
        <h3>Payments</h3>
        <table class="trail">
            @foreach($document->payments as $p)
                <tr><td class="when">{{ $p->paid_on->format('j M Y') }}</td>
                    <td>{{ $p->number }} · {{ $p->method->label() }} {{ $p->transaction_reference }} · gross ₦{{ number_format((float) $p->gross_amount, 2) }}, net ₦{{ number_format((float) $p->net_amount, 2) }}@if($p->reversed_at) · <strong>reversed</strong>@endif</td></tr>
            @endforeach
        </table>
    @endif
    @include('pdf.partials.record')
</div>

</body>
</html>
