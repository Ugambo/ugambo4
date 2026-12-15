<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Reminder {{ $letter->number }}</title>
@include('pdf.partials.tps-head')
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $letter->number }} · Outstanding returns of non-tax revenue</div>
@include('pdf.partials.tps-letterhead')
<table style="width: 100%; margin-bottom: 5mm">
    <tr><td>Ref: {{ $letter->number }}</td><td style="text-align: right">{{ $letter->happened_on->format('j F Y') }}</td></tr>
</table>
<p>{{ $letter->mda->contact_title ?: 'The Head' }}{{ $letter->mda->contact_name ? ' ('.$letter->mda->contact_name.')' : '' }}<br>
    {{ $letter->mda->name }}<br>
    {!! nl2br(e($letter->mda->address ?: 'Katsina')) !!}</p>
<p>Sir/Madam,</p>
<p style="text-align: center"><strong>RE: OUTSTANDING RETURNS OF NON-TAX REVENUE</strong></p>
<p>Our records show that the {{ $letter->mda->isQuarterly() ? 'quarterly' : 'monthly' }} returns of revenue
    collected by the {{ $letter->mda->name }} on behalf of the State Government have not been received for the following
    {{ count($letter->periods) === 1 ? 'period' : 'periods' }}:</p>
<table class="kv" style="width: 70%">
    @foreach($letter->periods as $i => $p)
        @php [$y, $m] = array_map('intval', explode('-', $p)); @endphp
        <tr><td style="width: 8mm">{{ $i + 1 }}.</td><td>{{ $letter->mda->periodLabel($y, $m) }}</td><td class="small">due {{ \App\Models\NtrMda::dueDate($y, $m)->format('j F Y') }}</td></tr>
    @endforeach
</table>
<p>Each return should show the revenue collected in the period, the amount paid into the State's account, and the
    receipts or bank tellers for the payments.</p>
<p>You are kindly requested to forward the outstanding returns to the Non-Tax Revenue Department of the Service within
    <strong>{{ $replyDays }} days</strong> of this letter, that is by {{ $letter->happened_on->copy()->addDays($replyDays)->format('j F Y') }}.
    Please quote our reference above in your reply.</p>
<p>Thank you for your cooperation.</p>
<p style="margin-top: 14mm">______________________________<br>
    {{ $signer?->name }}<br>
    <span class="small">{{ $signer?->designation ?: 'Director, Non-Tax Revenue' }}<br>For: Executive Chairman, {{ $org['name'] }}</span></p>
</body>
</html>
