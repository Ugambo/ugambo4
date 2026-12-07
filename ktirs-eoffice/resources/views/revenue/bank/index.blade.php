@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Bank reconciliation">
    <x-slot name="header">Bank reconciliation</x-slot>
    @include('revenue.partials.nav')

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card card-body"><p class="text-xs text-gray-500">Bank credits</p><p class="text-lg font-semibold tabular-nums">{{ $n($summary['credits_total']) }}</p><p class="text-xs text-gray-500">{{ $summary['credits'] }} line(s)</p></div>
        <div class="card card-body"><p class="text-xs text-gray-500">Credits not matched</p><p @class(['text-lg font-semibold tabular-nums', 'text-red-700' => $summary['credits_unmatched'] > 0])>{{ $n($summary['credits_unmatched_total']) }}</p><p class="text-xs text-gray-500">{{ $summary['credits_unmatched'] }} line(s) · not revenue {{ $n($summary['credits_excluded_total']) }}</p></div>
        <div class="card card-body"><p class="text-xs text-gray-500">Receipts</p><p class="text-lg font-semibold tabular-nums">{{ $n($summary['receipts_total']) }}</p><p class="text-xs text-gray-500">{{ $summary['receipts'] }} receipt(s)</p></div>
        <div class="card card-body"><p class="text-xs text-gray-500">Receipts with no bank credit</p><p @class(['text-lg font-semibold tabular-nums', 'text-red-700' => $summary['receipts_unmatched'] > 0])>{{ $n($summary['receipts_unmatched_total']) }}</p><p class="text-xs text-gray-500"><a href="{{ route('revenue.collections.index', ['match' => 'unmatched', 'from' => $filters['from'], 'to' => $filters['to']]) }}" class="text-brand-700 hover:underline">{{ $summary['receipts_unmatched'] }} receipt(s)</a></p></div>
    </div>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-7">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Reference or narration" class="form-input"></div>
        <div><label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input"><option value="">All</option>@foreach($statuses as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="bank" class="form-label">Bank</label>
            <select id="bank" name="bank" class="form-input"><option value="">All</option>@foreach($banks as $b)<option value="{{ $b }}" @selected(($filters['bank'] ?? '') === $b)>{{ $b }}</option>@endforeach</select></div>
        <div><label for="from" class="form-label">Value date from</label><input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="form-input"></div>
        <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="form-input"></div>
        <div class="flex items-end"><button class="btn-secondary">Show</button></div>
        @if($canManage)
            <div class="col-span-2 flex flex-wrap gap-2 lg:col-span-7">
                <a href="{{ route('revenue.bank.import') }}" class="btn-primary whitespace-nowrap"><x-icon name="upload" class="h-4 w-4" /> Import a statement</a>
            </div>
        @endif
    </form>
    @if($canManage)
        <form method="POST" action="{{ route('revenue.bank.auto-match') }}" class="mb-4">@csrf<button class="btn-secondary btn-sm">Match automatically</button>
            <span class="ml-2 text-sm text-gray-600">By bank and reference, or by bank, amount and a date within {{ \App\Services\TaxAdmin\ReconciliationService::DATE_WINDOW }} days.</span></form>
    @endif

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Value date</th><th>Bank · account</th><th>Reference · narration</th><th class="text-right">Amount</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($lines as $l)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('revenue.bank.show', $l) }}" class="text-brand-700 hover:underline">{{ $l->value_date->format('j M Y') }}</a></td>
                    <td>{{ $l->bank }}<div class="font-mono text-xs text-gray-500">{{ $l->account }}</div></td>
                    <td><span class="break-all font-mono text-xs">{{ $l->reference ?? '—' }}</span><div class="text-xs text-gray-500">{{ $l->narration }}</div></td>
                    <td class="text-right tabular-nums">{{ $n($l->amount) }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $l->status->badgeClasses() }}">{{ $l->status->label() }}</span>@if($l->collections_count) <span class="text-xs text-gray-500">{{ $l->collections_count }} receipt(s)</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">No bank credits in this period.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $lines->links() }}</div>
    </section>

    @if($statements->isNotEmpty())
        <section class="card mt-6">
            <div class="card-header"><h2 class="font-semibold">Statements imported</h2></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach($statements as $s)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5"><span>{{ $s->bank }} <span class="font-mono text-xs text-gray-500">{{ $s->account }}</span></span>
                        <span class="text-gray-600">{{ $s->period_from->format('j M') }} – {{ $s->period_to->format('j M Y') }} · {{ $s->lines }} credit(s) · {{ $n($s->total) }}</span>
                        <span class="text-xs text-gray-500">{{ $s->importer->name }}, {{ $s->created_at->format('j M Y') }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
</x-app-layout>
