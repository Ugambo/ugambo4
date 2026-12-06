@php
    $n = fn ($a) => \App\Http\Controllers\Revenue\ReturnController::naira($a);
    $pc = fn ($a, $t) => \App\Http\Controllers\Revenue\ReturnController::percent($a, $t);
    $targetTotal = array_sum($targets);
@endphp
<x-app-layout :title="$return->reference">
    <x-slot name="header">Collection return: {{ $return->centre->name }}, {{ $return->periodLabel() }}</x-slot>
    @include('revenue.partials.nav')

    @if($return->status === \App\Enums\ReturnStatus::Queried && $return->query_note)
        <div class="mb-4 rounded-md border-2 border-red-300 bg-red-50 p-4 text-sm text-red-900">
            <p class="font-semibold">Queried on {{ $return->queried_at?->format('j M Y') }}:</p>
            <p class="whitespace-pre-line">{{ $return->query_note }}</p>
        </div>
    @endif

    <section class="card mb-4">
        <div class="card-header">
            <div>
                <h2 class="font-mono font-semibold">{{ $return->reference }}</h2>
                <p class="text-xs text-gray-500">Due by {{ $return->dueOn()->format('j F Y') }}@if($return->submitted_at) · sent {{ $return->submitted_at->format('j M Y') }}@if($return->daysLate())<span class="text-red-700">, {{ $return->daysLate() }} days late</span>@endif @endif</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="badge {{ $return->status->badgeClasses() }}">{{ $return->status->label() }}</span>
                @if($can['edit'])<a href="{{ route('revenue.returns.edit', $return) }}" class="btn-secondary btn-sm"><x-icon name="pencil" class="h-4 w-4" /> Enter figures</a>@endif
                <a href="{{ route('revenue.returns.pdf', $return) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Print (PDF)</a>
            </div>
        </div>
        <dl class="grid grid-cols-1 gap-x-6 gap-y-3 p-4 text-sm sm:grid-cols-4">
            <div><dt class="text-gray-500">Target for the month</dt><dd class="font-medium">{{ $targetTotal ? $n($targetTotal) : '—' }}</dd></div>
            <div><dt class="text-gray-500">Collected</dt><dd class="font-medium">{{ $n($return->total_collected) }} <span class="text-gray-500">({{ $pc((float) $return->total_collected, $targetTotal) }})</span></dd></div>
            <div><dt class="text-gray-500">Paid into the bank</dt><dd class="font-medium">{{ $n($return->total_banked) }}</dd></div>
            <div><dt class="text-gray-500">Not yet banked</dt><dd @class(['font-medium', 'text-red-700' => (float) $return->total_collected - (float) $return->total_banked > 0.004])>{{ $n((float) $return->total_collected - (float) $return->total_banked) }}</dd></div>
            @if($return->remarks)<div class="sm:col-span-4"><dt class="text-gray-500">Remarks and variance notes</dt><dd class="whitespace-pre-line">{{ $return->remarks }}</dd></div>@endif
        </dl>
    </section>

    <section class="card mb-4 overflow-x-auto">
        <table class="table">
            <thead><tr><th>Tax head</th><th class="text-right">Target</th><th class="text-right">Collected</th><th class="text-right">Achieved</th><th class="text-right">Banked</th><th class="text-right hidden sm:table-cell">Receipts</th><th class="hidden md:table-cell">Note</th></tr></thead>
            <tbody>
            @forelse($return->lines->sortBy(fn ($l) => $l->taxHead->sort_order) as $line)
                @php $t = $targets[$line->tax_head_id] ?? 0; @endphp
                <tr>
                    <td>{{ $line->taxHead->name }}</td>
                    <td class="text-right">{{ $t ? $n($t) : '—' }}</td>
                    <td class="text-right font-medium">{{ $n($line->collected) }}</td>
                    <td class="text-right">{{ $pc((float) $line->collected, $t) }}</td>
                    <td class="text-right">{{ $n($line->banked) }}</td>
                    <td class="text-right hidden sm:table-cell">{{ $line->receipts ?? '—' }}</td>
                    <td class="hidden md:table-cell text-gray-600">{{ $line->note }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No figures entered yet.</td></tr>
            @endforelse
            </tbody>
            @if($return->lines->isNotEmpty())
                <tfoot><tr class="font-semibold"><td>Total</td><td class="text-right">{{ $targetTotal ? $n($targetTotal) : '—' }}</td><td class="text-right">{{ $n($return->total_collected) }}</td>
                    <td class="text-right">{{ $pc((float) $return->total_collected, $targetTotal) }}</td><td class="text-right">{{ $n($return->total_banked) }}</td><td class="hidden sm:table-cell"></td><td class="hidden md:table-cell"></td></tr></tfoot>
            @endif
        </table>
    </section>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 [&>*]:min-w-0">
        <section class="card">
            <div class="card-header"><h3 class="font-semibold">Trail</h3></div>
            <ol class="space-y-2 p-4 text-sm">
                @forelse($return->steps as $step)
                    <li><span class="font-medium">{{ $step->label() }}</span> by {{ $step->user?->name ?? '—' }} <span class="text-gray-500">· {{ $step->created_at?->format('j M Y, H:i') }}</span>
                        @if($step->note)<span class="block text-gray-600">“{{ $step->note }}”</span>@endif</li>
                @empty
                    <li class="text-gray-500">Nothing yet.</li>
                @endforelse
            </ol>
            @if($return->attachments->isNotEmpty())
                <div class="border-t border-gray-100 p-4 text-sm">
                    <p class="mb-1 font-medium">Bank evidence and schedules</p>
                    <ul class="space-y-1">@foreach($return->attachments as $a)<li><a href="{{ route('revenue.returns.attachment', [$return, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a> <span class="text-xs text-gray-500">{{ $a->humanSize() }}</span></li>@endforeach</ul>
                </div>
            @endif
        </section>

        @if(in_array(true, $can, true))
            <section class="card">
                <div class="card-header"><h3 class="font-semibold">Action</h3></div>
                <div class="space-y-4 p-4 text-sm">
                    @if($can['submit'])
                        <form method="POST" action="{{ route('revenue.returns.submit', $return) }}">@csrf
                            <p class="mb-2 text-gray-600">By submitting you certify that these figures are correct and agree with the bank.</p>
                            <button class="btn-primary">Submit the return</button></form>
                    @endif
                    @if($can['verify'])
                        <form method="POST" action="{{ route('revenue.returns.verify', $return) }}" class="space-y-2">@csrf
                            <label for="verify-note" class="form-label">Note (optional)</label><textarea id="verify-note" name="note" rows="2" class="form-input"></textarea>
                            <button class="btn-primary">Verify and send to Revenue Accounting</button></form>
                    @endif
                    @if($can['accept'])
                        <form method="POST" action="{{ route('revenue.returns.accept', $return) }}" class="space-y-2">@csrf
                            <label for="accept-note" class="form-label">Note (optional)</label><textarea id="accept-note" name="note" rows="2" class="form-input"></textarea>
                            <button class="btn-primary">Accept the return</button></form>
                    @endif
                    @if($can['query'])
                        <form method="POST" action="{{ route('revenue.returns.query', $return) }}" class="space-y-2 border-t border-gray-100 pt-4">@csrf
                            <label for="query-note" class="form-label">Query: what should the office correct?</label><textarea id="query-note" name="note" rows="2" class="form-input" required></textarea>
                            <button class="btn-danger btn-sm">Send back to the office</button></form>
                    @endif
                    @if($can['reopen'])
                        <form method="POST" action="{{ route('revenue.returns.reopen', $return) }}" class="space-y-2">@csrf
                            <label for="reopen-note" class="form-label">Reopen for correction: why?</label><textarea id="reopen-note" name="note" rows="2" class="form-input" required></textarea>
                            <button class="btn-secondary btn-sm">Reopen</button></form>
                    @endif
                    @if($can['edit'] && ! $can['submit'])
                        <p class="text-gray-600">When the figures are complete, the {{ $return->centre->isAreaOffice() ? 'Area Revenue Controller' : 'Director' }}
                            ({{ $return->centre->submitter()?->name ?? 'post vacant' }}) submits the return.</p>
                    @endif
                </div>
            </section>
        @endif
    </div>
</x-app-layout>
