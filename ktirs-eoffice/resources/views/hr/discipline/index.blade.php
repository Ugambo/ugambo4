<x-app-layout title="Disciplinary cases">
    <x-slot name="header">Disciplinary cases</x-slot>
    @include('hr.discipline.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, subject or officer" class="form-input"></div>
        <div class="col-span-2"><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="to_me" @selected($filters['status'] === 'to_me')>Waiting for me{{ $toMe ? ' ('.$toMe.')' : '' }}</option>
                @if($mine)<option value="mine" @selected($filters['status'] === 'mine')>Queries to me</option>@endif
                <option value="open" @selected($filters['status'] === 'open')>All open</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($issues)<a href="{{ route('hr.discipline.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Issue a query</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Case</th><th>Officer</th><th>Subject</th><th>Issued</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($cases as $c)
                @php $own = $c->user_id === auth()->id(); @endphp
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('hr.discipline.show', $c) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $c->number }}</a>
                        <div class="text-xs text-gray-500">{{ $c->category->label() }}</div></td>
                    <td class="min-w-44">{{ $c->staff?->displayName() }}<div class="text-xs text-gray-500">{{ $c->staff?->file_number }} · {{ $c->directorate?->abbreviation ?? $c->directorate?->name }}</div></td>
                    <td class="min-w-48">{{ $c->subject }}<div class="text-xs text-gray-500">By {{ $c->issuer?->name }}</div></td>
                    <td class="whitespace-nowrap">{{ $c->created_at->format('j M Y') }}
                        @if($c->isReplyOverdue())<div class="text-xs font-medium text-red-700">Reply overdue since {{ $c->reply_due_on->format('j M') }}</div>
                        @elseif($c->status->value === 'query')<div class="text-xs text-gray-500">Reply by {{ $c->reply_due_on->format('j M Y') }}</div>@endif</td>
                    <td class="min-w-32"><span class="badge whitespace-normal {{ $c->status->badgeClasses() }}">{{ $own ? $c->status->officerLabel() : $c->status->label() }}</span>
                        @if(! $own && $c->finalPenalty())<div class="text-xs text-gray-500">{{ $c->finalPenalty()->label() }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">No cases here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $cases->links() }}</div>
    </section>
</x-app-layout>
