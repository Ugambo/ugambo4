<x-app-layout title="Orders and contracts">
    <x-slot name="header">Orders and contracts</x-slot>
    @include('procurement.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Order, request or title" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="outstanding" @selected($filters['status'] === 'outstanding')>Awaiting delivery or completion</option>
                <option value="late" @selected($filters['status'] === 'late')>Late</option>
                <option value="to_pay" @selected($filters['status'] === 'to_pay')>Delivered, no voucher yet</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All</option></select></div>
        <div><label for="kind" class="form-label">Kind</label>
            <select id="kind" name="kind" class="form-input"><option value="">Both</option><option value="lpo" @selected(($filters['kind'] ?? '') === 'lpo')>Local purchase orders</option><option value="contract" @selected(($filters['kind'] ?? '') === 'contract')>Contracts</option></select></div>
        @if($suppliers->isNotEmpty())
            <div><label for="supplier_id" class="form-label">Supplier</label>
                <select id="supplier_id" name="supplier_id" class="form-input"><option value="">Any</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(($filters['supplier_id'] ?? '') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        @endif
        <div class="flex items-end"><button class="btn-secondary">Show</button></div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Order</th><th>Supplier</th><th>For</th><th>Due</th><th class="text-right">Value (₦)</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($orders as $o)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('procurement.orders.show', $o) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $o->number }}</a>
                        <div class="text-xs text-gray-500">{{ $o->kind === 'contract' ? 'Contract' : 'LPO' }} · {{ $o->issued_on->format('j M Y') }}</div></td>
                    <td class="min-w-40">{{ $o->supplier?->name }}</td>
                    <td class="min-w-48">{{ $o->request?->title }}<div class="text-xs text-gray-500">{{ $o->request?->directorate?->name }}</div></td>
                    <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $o->isLate()])>{{ $o->due_on->format('j M Y') }}</td>
                    <td class="whitespace-nowrap text-right">{{ number_format((float) $o->total, 2) }}</td>
                    <td class="min-w-32"><span class="badge whitespace-normal {{ $o->status->badgeClasses() }}">{{ $o->status->label() }}</span>
                        @if($o->voucher)<div class="text-xs text-gray-500">Voucher {{ $o->voucher->reference ?? 'drafted' }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No orders here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $orders->links() }}</div>
    </section>
</x-app-layout>
