@php
    use App\Support\Letterhead;
    $lh = Letterhead::org();
    $unitOf = fn ($u) => $u?->directorate ? Letterhead::unitName($u->directorate) : null;
    $to = $document->addressedTo;
    $through = $document->plannedRoute()->slice(0, -1)->values();
    $authorSig = $document->signatures->firstWhere('kind', 'author');
    $approvals = $document->signatures->whereIn('kind', ['approval', 'hr'])->keyBy('movement_id');
    // The minutes officers wrote on the memo as it passed, as they would be written in its margin
    $minutes = $document->movements->filter(fn ($m) => $m->minute || in_array($m->action->value, ['approved', 'rejected', 'noted', 'closed'], true))->values();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $document->reference }}</title>
@include('pdf.partials.styles')
<style>
    @page { margin: 14mm 20mm 28mm 20mm; }
    body { font-family: 'DejaVu Serif', serif; font-size: 11pt; line-height: 1.5; }
    .mh td { vertical-align: middle; }
    .mh .org { font-family: 'DejaVu Serif', serif; font-weight: bold; font-size: 12.5pt; color: #111; margin: 0; line-height: 1.3; white-space: nowrap; }
    .mh .unit { font-family: 'DejaVu Serif', serif; font-weight: bold; font-size: 11.5pt; line-height: 1.3; }
    .memo-title { text-align: center; font-weight: bold; font-size: 13pt; letter-spacing: 1pt; margin: 4mm 0 3mm; text-decoration: underline; }
    .fields td { padding: 0.8mm 0; vertical-align: top; }
    .fields td.k { width: 24mm; font-weight: bold; }
    .rule { border-bottom: 1.4pt solid #111; margin: 1.5mm 0 4mm; }
    .body { text-align: justify; margin: 0; }
    .body p, .body div { margin: 0 0 3mm; }
    .msig { margin-top: 6mm; margin-left: 95mm; }
    .msig .name { font-weight: bold; text-transform: uppercase; }
    .msig .desig { font-weight: bold; font-style: italic; }
    .minutes { margin-top: 7mm; border-top: 0.6pt dashed #777; padding-top: 2mm; }
    .minutes .label { font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; font-weight: bold; color: #555; letter-spacing: 1pt; }
    .minute { margin: 2.5mm 0 0 0; font-style: italic; font-size: 10.5pt; page-break-inside: avoid; }
    .minute .who { font-style: normal; font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; color: #333; }
    .minute img { height: 11mm; max-width: 40mm; vertical-align: middle; }
</style>
</head>
<body>

@include('pdf.partials.footer')

@if($document->is_confidential)<div class="conf">CONFIDENTIAL</div>@endif

<table class="mh">
    <tr>
        <td style="width: 24mm;">@if($logo)<img src="{{ $logo }}" alt="" style="height: 22mm;">@endif</td>
        <td style="text-align: center;">
            <div class="org">{{ mb_strtoupper($lh['name']) }}</div>
            @foreach(Letterhead::memoLines($document->directorate, $document->department, $document->creator) as $line)
                <div class="unit">{{ $line }}</div>
            @endforeach
        </td>
        <td style="width: 24mm;"></td>
    </tr>
</table>

<div style="text-align: right; font-family: 'DejaVu Sans', sans-serif; font-size: 7pt; color: #444; margin-top: 1mm;">{{ $document->reference }}@if($document->file) · File: {{ $document->file->file_number }}@endif</div>
<div class="memo-title" style="margin-top: 1mm;">INTERNAL MEMO</div>

<table class="fields">
    <tr><td class="k">To:</td><td>@foreach(Letterhead::addressLines($to, $unitOf($to)) as $line){{ $line }}<br>@endforeach</td></tr>
    @if($through->isNotEmpty())
        <tr><td class="k">Through:</td><td>@foreach($through as $u)@foreach(Letterhead::addressLines($u, $unitOf($u)) as $line){{ $line }}<br>@endforeach @endforeach</td></tr>
    @endif
    <tr><td class="k">From:</td><td>@foreach(Letterhead::addressLines($document->creator, $unitOf($document->creator)) as $line){{ $line }}<br>@endforeach</td></tr>
    <tr><td class="k">Subject:</td><td style="font-weight: bold;">{{ $document->subject }}</td></tr>
    @if($document->related)<tr><td class="k">Ref:</td><td>{{ $document->related->reference }}</td></tr>@endif
    <tr><td class="k">Date:</td><td>{{ Letterhead::date($document->sent_at ?? $document->created_at) }}</td></tr>
</table>
<div class="rule"></div>

@if($document->body)<div class="body">{!! $document->body !!}</div>@endif

<div class="msig">
    @if($authorSig && ($img = $signatureImages[$authorSig->id] ?? null))<img class="sig-img" src="{{ $img }}" alt="">@else<div style="height: 12mm;"></div>@endif
    <div class="name">{{ $document->creator->name }}</div>
    <div class="desig">{{ $document->creator->designation ?: $document->creator->rank->label() }}</div>
</div>

@if($document->ccUsers->isNotEmpty())
    <p style="font-size: 9.5pt; margin-top: 4mm;"><strong>cc:</strong> {{ $document->ccUsers->map(fn ($u) => $u->designation ?: $u->name)->unique()->join('; ') }}</p>
@endif

@if($minutes->isNotEmpty())
    <div class="minutes">
        <div class="label">MINUTES</div>
        @foreach($minutes as $m)
            @php $sig = $approvals->get($m->id); @endphp
            <div class="minute">
                {{ $m->minute ?: $m->action->label().'.' }}
                @if($sig && ($img = $signatureImages[$sig->id] ?? null))<img src="{{ $img }}" alt="">@endif
                <br><span class="who">{{ $m->actorLabel() }} · {{ $m->action->label() }}@if($m->to) to {{ $m->to->name }}@endif · {{ $m->created_at->format('j/n/Y') }}</span>
            </div>
        @endforeach
    </div>
@endif

<p class="small" style="margin-top: 5mm; font-family: 'DejaVu Sans', sans-serif;">
    Status at printing: <span class="status">{{ $document->status->label() }}</span>@if($document->isFinallyApproved()) (final approval by {{ $document->finalApprover->name }})@endif.
</p>

</body>
</html>
