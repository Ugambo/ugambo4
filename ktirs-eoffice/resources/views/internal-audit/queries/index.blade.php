<x-app-layout title="Audit queries">
    <x-slot name="header">Audit queries</x-slot>
    @include('internal-audit.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number or subject" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="to_me" @selected($filters['status'] === 'to_me')>Waiting for my reply</option>
                @if($auditor)<option value="raised" @selected($filters['status'] === 'raised')>Raised by me</option>@endif
                <option value="open" @selected($filters['status'] === 'open')>All open</option>
                <option value="overdue" @selected($filters['status'] === 'overdue')>Reply overdue</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        @if($units->isNotEmpty())
            <div><label for="directorate_id" class="form-label">Unit</label>
                <select id="directorate_id" name="directorate_id" class="form-input"><option value="">Any</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected(($filters['directorate_id'] ?? '') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        @endif
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($auditor)<a href="{{ route('internal-audit.queries.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Raise a query</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Query</th><th>Subject</th><th>To</th><th>Raised by</th><th>Reply due</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($queries as $q)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('internal-audit.queries.show', $q) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $q->number }}</a>
                        @if($q->voucher)<div><span class="badge bg-gold-100 text-gold-900">Voucher</span></div>@endif</td>
                    <td class="min-w-48">{{ $q->subject }}</td>
                    <td class="min-w-40">{{ $q->addressee?->name }}<div class="text-xs text-gray-500">{{ $q->directorate?->name }}</div></td>
                    <td>{{ $q->raiser?->name }}</td>
                    <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $q->isOverdue()])>{{ $q->due_on->format('j M Y') }}</td>
                    <td class="min-w-28"><span class="badge whitespace-normal {{ $q->status->badgeClasses() }}">{{ $q->status->label() }}</span>@if($q->outcome)<div class="text-xs text-gray-500">{{ $q->outcome === 'satisfactory' ? 'Satisfactory' : 'Unsatisfactory' }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No queries here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $queries->links() }}</div>
    </section>
</x-app-layout>
