<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $d->reference }}</title>
@include('pdf.partials.tps-head')
<style>
    table.list { width: 100%; border-collapse: collapse; font-size: 8.5pt; margin-top: 3mm; }
    table.list th, table.list td { border: 0.6pt solid #999; padding: 1.2mm 1.6mm; text-align: left; vertical-align: top; }
    table.list th { background: #eef2ef; }
</style>
</head>
<body>
<div class="foot">{{ $org['short'] }} · {{ $d->reference }} · printed {{ now()->format('j M Y, H:i') }}</div>
@include('pdf.partials.tps-letterhead')
<h1>{{ $d->status === \App\Enums\DisposalStatus::Destroyed ? 'CERTIFICATE OF DESTRUCTION OF RECORDS' : 'APPROVED DISPOSAL LIST' }}</h1>
<table class="kv">
    <tr><td class="k">Reference</td><td>{{ $d->reference }}</td></tr>
    <tr><td class="k">Proposed</td><td>{{ $d->proposed_at->format('j F Y') }} by {{ $d->proposer?->name }}</td></tr>
    <tr><td class="k">Approved</td><td>{{ $d->decided_at?->format('j F Y') }} by {{ $d->decider?->name }}{{ $d->decision_note ? ': '.$d->decision_note : '' }}</td></tr>
    <tr><td class="k">Reason</td><td>{{ $d->reason }}</td></tr>
    <tr><td class="k">Method</td><td>{{ $d->method->label() }}</td></tr>
    @if($d->destroyed_on)
        <tr><td class="k">Destroyed</td><td>{{ $d->destroyed_on->format('j F Y') }}, by {{ $d->destroyer?->name }}, witnessed by {{ $d->witness_name }}</td></tr>
    @endif
</table>

<table class="list">
    <thead><tr><th>#</th><th>File number</th><th>Title</th><th>Office</th><th>Opened</th><th>Closed</th><th>Folios</th></tr></thead>
    <tbody>
        @foreach($d->files as $f)
            <tr>
                <td>{{ $loop->iteration }}</td><td>{{ $f->file_number }}</td><td>{{ $f->title }}</td><td>{{ $f->directorate?->abbreviation }}</td>
                <td>{{ $f->opened_on?->format('d/m/Y') }}</td><td>{{ $f->closed_on?->format('d/m/Y') }}</td><td>{{ $f->last_folio }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<p class="small">{{ $d->files->count() }} file(s). Only the paper files listed were destroyed. Their entries in the file register and their electronic folios are kept in the e-Office.</p>

@if($d->destroyed_on)
    <table style="width:100%; margin-top: 14mm; font-size: 9pt">
        <tr>
            <td style="width:50%">______________________________<br>{{ $d->destroyer?->name }}<br><span class="small">Destroyed by</span></td>
            <td>______________________________<br>{{ $d->witness_name }}<br><span class="small">Witness</span></td>
        </tr>
    </table>
@endif
</body>
</html>
