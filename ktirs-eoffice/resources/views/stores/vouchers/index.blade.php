<x-app-layout title="Store vouchers">
    <x-slot name="header">Store vouchers</x-slot>
    @include('stores.partials.nav')

    <p class="mb-4 text-sm text-gray-600">Every receipt, issue, return, transfer, adjustment and count. {{ number_format($vouchers->total()) }} match.</p>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-7">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Voucher, supplier, invoice, LPO, requisition"></div>
        <div>
            <label for="kind" class="form-label">Kind</label>
            <select id="kind" name="kind" class="form-input"><option value="">All</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select>
        </div>
        <div>
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input"><option value="">All</option>@foreach($statuses as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach</select>
        </div>
        <div>
            <label for="store" class="form-label">Store</label>
            <select id="store" name="store" class="form-input"><option value="">All</option>@foreach($stores as $v => $l)<option value="{{ $v }}" @selected((string) ($filters['store'] ?? '') === (string) $v)>{{ $l }}</option>@endforeach</select>
        </div>
        <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="form-input"></div>
        <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="form-input"></div>
        <div class="col-span-2 flex flex-wrap items-end gap-3 lg:col-span-7">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="unconfirmed" value="1" @checked($filters['unconfirmed'] ?? false) class="rounded border-gray-300 text-brand-700"> Issues not yet confirmed by the receiver</label>
            <button class="btn-primary sm:ml-auto">Filter</button><a href="{{ route('stores.vouchers.index') }}" class="btn-secondary">Clear</a>
        </div>
    </form>

    <div class="card">@include('stores.vouchers.partials.table', ['vouchers' => $vouchers])</div>
    <div class="mt-4">{{ $vouchers->links() }}</div>
</x-app-layout>
