@php $n = fn ($v) => '₦'.number_format((float) $v, 2); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Tax clearance certificate {{ $app->tcc_number }}</title>
<style>
    @page { margin: 12mm 16mm 16mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #111; line-height: 1.45; }
    .frame { border: 2pt solid #14532d; padding: 6mm 8mm; }
    .head { text-align: center; padding-bottom: 2mm; }
    .head img { height: 18mm; }
    .org { font-size: 13pt; font-weight: bold; color: #14532d; }
    .contact { font-size: 8pt; color: #444; }
    h1 { font-size: 15pt; text-align: center; color: #14532d; margin: 3mm 0 1mm; letter-spacing: 1pt; }
    .no { text-align: center; font-size: 10pt; margin-bottom: 4mm; }
    table.meta { width: 100%; margin: 2mm 0 3mm; }
    table.meta td { padding: 1mm 0; vertical-align: top; }
    table.meta td.l { width: 32%; color: #444; }
    table.t { border-collapse: collapse; width: 100%; margin: 2mm 0 4mm; }
    table.t th { background: #14532d; color: #fff; text-align: left; padding: 1.8mm; font-size: 8.5pt; }
    table.t td { padding: 1.8mm; border-bottom: 0.4pt solid #ccc; }
    .r { text-align: right; }
    table.foot { width: 100%; margin-top: 8mm; }
    table.foot td { vertical-align: bottom; }
    .small { font-size: 7.5pt; color: #444; }
</style>
</head>
<body>
<div class="frame">
    <div class="head">
        @if($logo)<img src="{{ $logo }}" alt=""><br>@endif
        <div class="org">{{ strtoupper($org['name']) }}</div>
        <div class="contact">{{ $org['address'] }}@if($org['phone']) · {{ $org['phone'] }}@endif</div>
    </div>
    <h1>TAX CLEARANCE CERTIFICATE</h1>
    <div class="no">No. <strong>{{ $app->tcc_number }}</strong></div>

    <p>This is to certify that the taxpayer named below has filed returns and paid the tax assessed for the years shown, and has no tax outstanding with the {{ $org['name'] }} as at the date of this certificate.</p>
    <table class="meta">
        <tr><td class="l">Name</td><td><strong>{{ $app->taxpayer->name }}</strong></td></tr>
        @if($app->taxpayer->tin)<tr><td class="l">TIN</td><td>{{ $app->taxpayer->tin }}</td></tr>@endif
        @if($app->taxpayer->rc_number)<tr><td class="l">RC number</td><td>{{ $app->taxpayer->rc_number }}</td></tr>@endif
        @if($app->taxpayer->address)<tr><td class="l">Address</td><td>{{ $app->taxpayer->address }}</td></tr>@endif
        @if($app->purpose)<tr><td class="l">Purpose</td><td>{{ $app->purpose }}</td></tr>@endif
    </table>

    <table class="t">
        <thead><tr><th>Year</th><th class="r">Income</th><th class="r">Tax assessed</th><th class="r">Tax paid</th></tr></thead>
        <tbody>
        @foreach($app->years as $y)
            <tr><td>{{ $y->year }}</td><td class="r">{{ $n($y->income) }}</td><td class="r">{{ $n($y->tax_assessed) }}</td><td class="r">{{ $n($y->tax_paid) }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <p>Issued on <strong>{{ $app->issued_on->format('j F Y') }}</strong>. Valid until <strong>{{ $app->expires_on->format('j F Y') }}</strong>.</p>

    <table class="foot"><tr>
        <td><p style="margin-top: 12mm"><strong>{{ $signatory['name'] ?: '________________________' }}</strong><br>{{ $signatory['title'] }}<br>for: Executive Chairman</p></td>
        <td class="r"><img src="{{ $qr }}" alt="" style="width: 26mm"><br><span class="small">Verify at {{ $url }}<br>Code: <strong>{{ $app->verify_code }}</strong></span></td>
    </tr></table>
    <p class="small">Any alteration makes this certificate void. Confirm it on the verification page or at any {{ $org['short'] }} office.</p>
</div>
</body>
</html>
