<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $order->kindLabel() }} {{ $order->number }}</title>
@include('pdf.partials.tps-head')
<style>
    table.kv td { padding: 1mm 1.8mm; }
    table.kv td.k { width: 26%; }
    table.lines { border-collapse: collapse; width: 100%; margin: 3mm 0; }
    table.lines th, table.lines td { border: 0.5pt solid #999; padding: 1.1mm 1.8mm; vertical-align: top; }
    table.lines th { background: #f0f4f1; font-size: 8.5pt; text-align: left; }
    table.lines td.n { text-align: right; white-space: nowrap; }
    ol.terms { margin: 1mm 0 0 4mm; padding: 0; font-size: 8pt; }
    table.sign { width: 100%; margin-top: 8mm; }
    table.sign td { width: 50%; vertical-align: top; font-size: 8.5pt; }
</style>
</head>
<body>
@php $pr = $order->request; $contract = $order->kind === 'contract'; @endphp
<div class="foot">{{ $org['short'] }} · {{ $order->number }} · {{ $order->kindLabel() }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<h1>{{ $contract ? 'AWARD OF CONTRACT' : 'LOCAL PURCHASE ORDER' }}</h1>
<table class="kv">
    <tr><td class="k">{{ $contract ? 'Contract number' : 'LPO number' }}</td><td><strong>{{ $order->number }}</strong></td></tr>
    <tr><td class="k">Date</td><td>{{ $order->issued_on->format('j F Y') }}</td></tr>
    <tr><td class="k">To</td><td><strong>{{ $order->supplier->name }}</strong>@if($order->supplier->address)<br>{{ $order->supplier->address }}@endif
        @if($order->supplier->registration_number || $order->supplier->tin)<br><span class="small">{{ collect([$order->supplier->registration_number ? 'RC/BN '.$order->supplier->registration_number : null, $order->supplier->tin ? 'TIN '.$order->supplier->tin : null])->filter()->implode(' · ') }}</span>@endif</td></tr>
    <tr><td class="k">Your quotation</td><td>{{ $order->quotation?->reference ?: '-' }}{{ $order->quotation ? ' of '.$order->quotation->quoted_on->format('j M Y') : '' }}</td></tr>
    <tr><td class="k">For</td><td>{{ $pr->title }}<br><span class="small">{{ $pr->directorate?->name }} · request {{ $pr->number }}</span></td></tr>
    <tr><td class="k">{{ $contract ? 'To be completed by' : 'Deliver by' }}</td><td><strong>{{ $order->due_on->format('j F Y') }}</strong></td></tr>
    @if($pr->budgetLine)<tr><td class="k">Budget line</td><td>{{ $pr->budgetLine->label() }}</td></tr>@endif
</table>
<p>{{ $contract ? 'You are awarded the contract for the works below, at the sum stated, on the conditions that follow.' : 'Please supply the following at the prices quoted, on the conditions that follow.' }}</p>
<table class="lines">
    <thead><tr><th style="width: 6%">#</th><th>Description</th><th style="width: 12%">Quantity</th><th style="width: 18%">Unit price (₦)</th><th style="width: 19%">Amount (₦)</th></tr></thead>
    <tbody>
    @foreach($order->lines as $l)
        <tr><td>{{ $l->line_no }}</td><td>{{ $l->description }}</td><td class="n">{{ rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.') }} {{ $l->unit }}</td>
            <td class="n">{{ number_format((float) $l->unit_price, 2) }}</td><td class="n">{{ number_format((float) $l->amount, 2) }}</td></tr>
    @endforeach
    <tr><td colspan="4" class="n"><strong>Total</strong></td><td class="n"><strong>{{ number_format((float) $order->total, 2) }}</strong></td></tr>
    </tbody>
</table>
<p class="small"><strong>Amount in words:</strong> {{ \App\Support\AmountInWords::naira($order->total) }}</p>
<p style="margin-bottom: 0"><strong>Conditions</strong></p>
<ol class="terms">
    <li>Quote the {{ $contract ? 'contract' : 'LPO' }} number on your {{ $contract ? 'certificates, invoices and letters' : 'delivery note and invoice' }}.</li>
    @if($contract)
        <li>The works are certified complete by the department concerned before any payment is made.</li>
    @else
        <li>Goods are delivered to the Service's store, where they are inspected and counted. Goods that do not match this order will be returned.</li>
    @endif
    <li>Payment is made by transfer to the account registered with us{{ $order->supplier->bank_name ? ' ('.$order->supplier->bank_name.')' : '' }}, after delivery or completion and less any tax deductible at source.</li>
    <li>This order lapses if it is not fulfilled by the date above, unless the Service agrees otherwise in writing.</li>
</ol>
<table class="sign"><tr>
    <td>______________________________<br>{{ $order->issuer?->name }}<br><span class="small">For: Procurement, {{ $org['name'] }}</span></td>
    <td>______________________________<br>Accepted for the supplier<br><span class="small">Name, signature and date</span></td>
</tr></table>
</body>
</html>
