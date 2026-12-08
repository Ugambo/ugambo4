<x-app-layout title="Tax clearance certificates">
    <x-slot name="header">Tax clearance certificates</x-slot>
    @include('tax-admin.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Application, TCC number or taxpayer" class="form-input"></div>
        <div><label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input"><option value="open" @selected($filters['status'] === 'open')>Being processed</option><option value="all" @selected($filters['status'] === 'all')>All</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="year" class="form-label">Received in</label><input id="year" name="year" type="number" min="2000" max="2100" value="{{ $filters['year'] ?? '' }}" class="form-input"></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="mine" value="1" @checked($filters['mine'] ?? false)> With me ({{ $withMe }})</label>
            <button class="btn-secondary">Show</button>
            @if($canAdd)<a href="{{ route('tax-admin.tcc.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Receive an application</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Application</th><th>Taxpayer</th><th>Office</th><th>File with</th><th>Decide by</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($apps as $a)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('tax-admin.tcc.show', $a) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $a->number }}</a><div class="text-xs text-gray-500">received {{ $a->received_on->format('j M Y') }}</div></td>
                    <td>{{ $a->taxpayer->name }}<div class="text-xs text-gray-500">{{ $a->purpose }}</div></td>
                    <td>{{ $a->office->name }}</td>
                    <td>@if($a->holder){{ $a->holder_id === auth()->id() ? 'You' : $a->holder->name }}@else<span class="text-gray-500">Closed</span>@endif</td>
                    <td class="whitespace-nowrap">@if($a->status->isOpen()){{ $a->dueOn()->format('j M Y') }}@if($a->isOverdue()) <span class="badge bg-red-100 text-red-800">Overdue</span>@endif @elseif($a->tcc_number)<span class="font-mono text-xs">{{ $a->tcc_number }}</span>@else — @endif</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $a->status->badgeClasses() }}">{{ $a->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No applications match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $apps->links() }}</div>
    </section>
</x-app-layout>
