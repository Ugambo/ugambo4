<x-app-layout title="Purchase requests">
    <x-slot name="header">Purchase requests</x-slot>
    @include('procurement.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number or title" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="to_me" @selected($filters['status'] === 'to_me')>Waiting for my decision{{ $waiting ? ' ('.$waiting.')' : '' }}</option>
                <option value="mine" @selected($filters['status'] === 'mine')>Raised by me</option>
                @if($officer)<option value="procurement" @selected($filters['status'] === 'procurement')>With Procurement</option>@endif
                <option value="open" @selected($filters['status'] === 'open')>All open</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        @if($units->isNotEmpty())
            <div><label for="directorate_id" class="form-label">Department</label>
                <select id="directorate_id" name="directorate_id" class="form-input"><option value="">Any</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected(($filters['directorate_id'] ?? '') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        @endif
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if(auth()->user()->directorate_id)<a href="{{ route('procurement.requests.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Raise a request</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Request</th><th>Title</th><th>Department</th><th>Raised</th><th class="text-right">Sum (₦)</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($requests as $r)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('procurement.requests.show', $r) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $r->number }}</a>
                        <div class="text-xs text-gray-500">{{ $r->kind->label() }}</div></td>
                    <td class="min-w-48">{{ $r->title }}@if($r->order)<div class="text-xs text-gray-500">{{ $r->order->number }}</div>@endif</td>
                    <td class="min-w-40">{{ $r->directorate?->name }}<div class="text-xs text-gray-500">{{ $r->requester?->name }}</div></td>
                    <td class="whitespace-nowrap">{{ $r->created_at->format('j M Y') }}</td>
                    <td class="whitespace-nowrap text-right">{{ number_format((float) ($r->approved_amount ?? $r->estimated_total), 2) }}</td>
                    <td class="min-w-32"><span class="badge whitespace-normal {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span>
                        @if(in_array($r->status->value, ['approval', 'award_review'], true) && $r->approver)<div class="text-xs text-gray-500">{{ $r->approver->name }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No requests here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $requests->links() }}</div>
    </section>
</x-app-layout>
