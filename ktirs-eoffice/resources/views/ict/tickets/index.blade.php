<x-app-layout title="ICT help desk">
    <x-slot name="header">{{ $officer ? 'ICT help desk' : 'My ICT requests' }}</x-slot>
    @include('ict.partials.nav')

    @if($toConfirm)
        <div class="mb-4 rounded-md border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-900">
            {{ $toConfirm }} of your requests {{ $toConfirm === 1 ? 'is' : 'are' }} resolved. Open {{ $toConfirm === 1 ? 'it' : 'them' }} to confirm the fix and rate the help, or to say it is still not fixed.
            <a href="{{ route('ict.tickets.index', ['status' => 'resolved']) }}" class="font-medium underline">Show</a>
        </div>
    @endif

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, subject, name or staff ID" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                @foreach(array_filter(['raised' => 'Raised by me', 'open' => 'Open', 'unassigned' => $officer ? 'Open, nobody has it' : null, 'mine' => $officer ? 'Open, with me' : null, 'overdue' => 'Overdue', 'all' => 'All']) as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="category" class="form-label">About</label>
            <select id="category" name="category" class="form-input"><option value="">Anything</option>
                @foreach($categories as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="priority" class="form-label">Priority</label>
            <select id="priority" name="priority" class="form-input"><option value="">Any</option>
                @foreach($priorities as $v => $l)<option value="{{ $v }}" @selected(($filters['priority'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-1">
            <button class="btn-secondary">Show</button>
            <a href="{{ route('ict.tickets.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> New request</a>
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Request</th><th>From</th><th>About</th><th>With</th><th>Due</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($tickets as $t)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('ict.tickets.show', $t) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $t->number }}</a>
                        <div class="text-xs text-gray-500">{{ $t->created_at->format('j M Y, H:i') }}</div></td>
                    <td>{{ $t->requester->name }}<div class="text-xs text-gray-500">{{ $t->unitName() }}</div></td>
                    <td class="min-w-48">{{ $t->subject }}<div class="text-xs text-gray-500">{{ $t->category->label() }} · <span class="badge {{ $t->priority->badgeClasses() }}">{{ $t->priority->short() }}</span></div></td>
                    <td>{{ $t->technician?->name ?? '—' }}</td>
                    <td class="whitespace-nowrap @if($t->isOverdue()) font-medium text-red-700 @endif">{{ $t->due_on->format('j M Y') }}@if($t->isOverdue())<div class="text-xs">overdue</div>@endif</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $t->status->badgeClasses() }}">{{ $t->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No requests match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $tickets->links() }}</div>
    </section>
</x-app-layout>
