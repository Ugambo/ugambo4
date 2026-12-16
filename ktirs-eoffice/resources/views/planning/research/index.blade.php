<x-app-layout title="Research">
    <x-slot name="header">Research and studies</x-slot>
    @include('planning.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number or title" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input" data-autosubmit>
                <option value="open" @selected($filters['status'] === 'open')>Open</option>
                <option value="mine" @selected($filters['status'] === 'mine')>Mine</option>
                @foreach(\App\Models\ResearchProject::STATUSES as $v => [$l])<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        <div><label for="kind" class="form-label">Kind</label>
            <select id="kind" name="kind" class="form-input" data-autosubmit><option value="">Any</option>
                @foreach(\App\Models\ResearchProject::KINDS as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($officer)<a href="{{ route('planning.research.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Propose research</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Project</th><th>Title</th><th>Lead</th><th>Period</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($projects as $p)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('planning.research.show', $p) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $p->number }}</a><div class="text-xs text-gray-500">{{ $p->kindLabel() }}</div></td>
                    <td class="min-w-56">{{ $p->title }}@if($p->directorate)<div class="text-xs text-gray-500">For {{ $p->directorate->name }}</div>@endif</td>
                    <td class="text-sm">{{ $p->lead?->name }}</td>
                    <td @class(['whitespace-nowrap text-sm', 'font-medium text-red-700' => $p->isLate()])>{{ $p->starts_on?->format('j M Y') ?? '—' }} – {{ $p->ends_on?->format('j M Y') ?? '—' }}</td>
                    <td><span class="badge {{ $p->statusClasses() }}">{{ $p->statusLabel() }}</span>@if($p->isLate())<span class="badge ml-1 bg-red-100 text-red-800">Past its end</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">No research here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $projects->links() }}</div>
    </section>
</x-app-layout>
