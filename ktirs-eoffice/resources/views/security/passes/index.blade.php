<x-app-layout title="Gate passes">
    <x-slot name="header">Gate passes</x-slot>
    @include('security.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number or items" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="live" @selected($filters['status'] === 'live')>Waiting, approved or out</option>
                <option value="to_me" @selected($filters['status'] === 'to_me')>Waiting for my approval</option>
                <option value="mine" @selected($filters['status'] === 'mine')>Asked for by me</option>
                <option value="overdue" @selected($filters['status'] === 'overdue')>Out past the return date</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-3">
            <button class="btn-secondary">Show</button>
            <a href="{{ route('security.passes.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Ask for a gate pass</a>
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Pass</th><th>Items</th><th>Asked by</th><th>Reason</th><th>Back by</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($passes as $p)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('security.passes.show', $p) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $p->number }}</a><div class="text-xs text-gray-500">{{ $p->created_at->format('j M Y') }}</div></td>
                    <td class="min-w-56">{{ \Illuminate\Support\Str::limit($p->items, 90) }}</td>
                    <td class="min-w-40">{{ $p->requester?->name }}<div class="text-xs text-gray-500">{{ $p->directorate?->name }}</div></td>
                    <td>{{ $p->reason->label() }}</td>
                    <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $p->isOverdue()])>{{ $p->returnable ? ($p->expected_return_on?->format('j M Y') ?? '—') : 'Not returning' }}</td>
                    <td class="min-w-28"><span class="badge whitespace-normal {{ $p->status->badgeClasses() }}">{{ $p->status->label() }}</span>
                        @if($p->status->value === 'requested')<div class="text-xs text-gray-500">With {{ $p->approver?->name }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No gate passes here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $passes->links() }}</div>
    </section>
</x-app-layout>
