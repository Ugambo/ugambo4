@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Refunds">
    <x-slot name="header">Refund claims</x-slot>
    @if(auth()->user()->canSeeTaxAdmin())@include('tax-admin.partials.nav')@endif

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Claim number or taxpayer" class="form-input"></div>
        <div><label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input"><option value="open" @selected($filters['status'] === 'open')>Open</option><option value="all" @selected($filters['status'] === 'all')>All</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-3">
            <button class="btn-secondary">Show</button>
            @if($canAdd)<a href="{{ route('tax-admin.refunds.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Record a claim</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Claim</th><th>Taxpayer</th><th>Tax · office</th><th class="text-right">Claimed</th><th class="text-right">Approved</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($refunds as $r)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('tax-admin.refunds.show', $r) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $r->number }}</a><div class="text-xs text-gray-500">received {{ $r->received_on->format('j M Y') }}</div></td>
                    <td>{{ $r->taxpayer->name }}</td>
                    <td>{{ $r->taxHead->name }}<div class="text-xs text-gray-500">{{ $r->office->name }}</div></td>
                    <td class="text-right tabular-nums">{{ $n($r->amount_claimed) }}</td>
                    <td class="text-right tabular-nums">{{ $r->amount_approved !== null ? $n($r->amount_approved) : '—' }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No refund claims match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $refunds->links() }}</div>
    </section>
</x-app-layout>
