<x-app-layout title="Legal advice">
    <x-slot name="header">{{ $officer ? 'Requests for legal advice' : 'Legal advice' }}</x-slot>
    @include('legal.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, subject or name" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="raised" @selected($filters['status'] === 'raised')>Asked by me</option>
                @if($officer)
                    <option value="mine" @selected($filters['status'] === 'mine')>With me</option>
                    <option value="unassigned" @selected($filters['status'] === 'unassigned')>Not yet assigned</option>
                @endif
                @if($officer || $unit)
                    <option value="open" @selected($filters['status'] === 'open')>All open</option>
                    <option value="overdue" @selected($filters['status'] === 'overdue')>Overdue</option>
                @endif
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        <div><label for="kind" class="form-label">Kind</label>
            <select id="kind" name="kind" class="form-input"><option value="">Any</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            <a href="{{ route('legal.advice.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Ask Legal for advice</a>
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Request</th><th>Subject</th><th>Asked by</th><th>Legal officer</th><th>Due</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($requests as $a)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('legal.advice.show', $a) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $a->number }}</a>
                        @if($a->urgent)<div><span class="badge bg-red-100 text-red-800">Urgent</span></div>@endif</td>
                    <td class="min-w-48">{{ $a->subject }}<div class="text-xs text-gray-500">{{ $a->kind->label() }}</div></td>
                    <td class="min-w-40">{{ $a->requester->name }}<div class="text-xs text-gray-500">{{ $a->unitName() }}</div></td>
                    <td>{{ $a->officer?->name ?? '—' }}</td>
                    <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $a->isOverdue()])>{{ $a->due_on->format('j M Y') }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $a->status->badgeClasses() }}">{{ $a->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No requests here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $requests->links() }}</div>
    </section>
</x-app-layout>
