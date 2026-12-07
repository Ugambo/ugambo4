@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Receipts">
    <x-slot name="header">Receipts from the payment platform</x-slot>
    @include('revenue.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-8">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Receipt, payer, TIN or reference" class="form-input"></div>
        <div><label for="head" class="form-label">Tax</label>
            <select id="head" name="head" class="form-input"><option value="">All</option>@foreach($heads as $h)<option value="{{ $h->id }}" @selected((int) ($filters['head'] ?? 0) === $h->id)>{{ $h->name }}</option>@endforeach</select></div>
        <div><label for="office" class="form-label">Office</label>
            <select id="office" name="office" class="form-input"><option value="">All</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) ($filters['office'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div><label for="mda" class="form-label">MDA</label>
            <select id="mda" name="mda" class="form-input"><option value="">All</option>@foreach($mdas as $m)<option value="{{ $m }}" @selected(($filters['mda'] ?? '') === $m)>{{ $m }}</option>@endforeach</select></div>
        <div><label for="match" class="form-label">Bank</label>
            <select id="match" name="match" class="form-input"><option value="">All</option><option value="matched" @selected(($filters['match'] ?? '') === 'matched')>Matched</option><option value="unmatched" @selected(($filters['match'] ?? '') === 'unmatched')>Not matched</option></select></div>
        <div><label for="from" class="form-label">Paid from</label><input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="form-input"></div>
        <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="form-input"></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-8">
            <button class="btn-secondary">Show</button>
            @if($canImport)<a href="{{ route('revenue.collections.import') }}" class="btn-primary whitespace-nowrap"><x-icon name="upload" class="h-4 w-4" /> Import receipts</a>@endif
            <span class="ml-auto self-center text-sm text-gray-700">{{ number_format((int) $total->n) }} receipt(s) · <strong class="tabular-nums">{{ $n($total->total) }}</strong></span>
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Receipt</th><th>Payer</th><th>Tax · office</th><th>Bank · reference</th><th class="text-right">Amount</th><th>Matched</th></tr></thead>
            <tbody>
            @forelse($receipts as $r)
                <tr>
                    <td class="whitespace-nowrap"><span class="font-mono text-xs">{{ $r->receipt_number }}</span><div class="text-xs text-gray-500">{{ $r->paid_on->format('j M Y') }}</div></td>
                    <td>{{ $r->payer_name }}<div class="font-mono text-xs text-gray-500">{{ $r->tin }}</div></td>
                    <td>{{ $r->taxHead->name }}<div class="text-xs text-gray-500">{{ $r->office->name }}@if($r->mda) · {{ $r->mda }}@endif</div></td>
                    <td>{{ $r->bank }}<div class="break-all font-mono text-xs text-gray-500">{{ $r->payment_reference }}</div></td>
                    <td class="text-right tabular-nums">{{ $n($r->amount) }}</td>
                    <td class="whitespace-nowrap">@if($r->bankLine)<span class="badge bg-brand-100 text-brand-800">Matched</span>@else<span class="badge bg-gray-100 text-gray-700">Not yet</span>@endif
                        @if($r->assessment)<div class="font-mono text-xs text-gray-500">{{ $r->assessment->number }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No receipts in this period.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $receipts->links() }}</div>
    </section>
</x-app-layout>
