<x-app-layout title="Press releases">
    <x-slot name="header">Press releases</x-slot>
    @include('pr.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number or title" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                @if($all)
                    <option value="all" @selected($filters['status'] === 'all')>All</option>
                    <option value="work" @selected($filters['status'] === 'work')>Being prepared</option>
                    @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                @else
                    <option value="issued" @selected($filters['status'] === 'issued')>Issued</option>
                    <option value="withdrawn" @selected($filters['status'] === 'withdrawn')>Withdrawn</option>
                    <option value="all" @selected($filters['status'] === 'all')>All I can see</option>
                @endif
                <option value="to_me" @selected($filters['status'] === 'to_me')>Waiting for my approval</option>
            </select></div>
        <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" min="2000" max="2100" value="{{ $filters['year'] ?? '' }}" class="form-input"></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($officer)<a href="{{ route('pr.releases.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Draft a press release</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Release</th><th>Title</th><th>Drafted by</th><th>Date</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($releases as $r)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('pr.releases.show', $r) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $r->number }}</a></td>
                    <td class="min-w-64">{{ $r->title }}@if($r->isEmbargoed())<div><span class="badge bg-gold-100 text-gold-900">Embargoed until {{ $r->embargo_until->format('j M, H:i') }}</span></div>@endif</td>
                    <td>{{ $r->drafter?->name }}</td>
                    <td class="whitespace-nowrap">{{ ($r->issued_at ?? $r->submitted_at ?? $r->created_at)->format('j M Y') }}</td>
                    <td class="min-w-28"><span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span>
                        @if($r->status->value === 'submitted')<div class="text-xs text-gray-500">With {{ $r->approver?->name }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">No press releases here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $releases->links() }}</div>
    </section>
</x-app-layout>
