<x-app-layout title="Internal audits">
    <x-slot name="header">Internal audits</x-slot>
    @include('internal-audit.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number or title" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="open" @selected($filters['status'] === 'open')>Open</option>
                @if($auditor)<option value="mine" @selected($filters['status'] === 'mine')>On my team</option>@endif
                <option value="late" @selected($filters['status'] === 'late')>Late</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All</option></select></div>
        @if($units->isNotEmpty())
            <div><label for="directorate_id" class="form-label">Unit</label>
                <select id="directorate_id" name="directorate_id" class="form-input"><option value="">Any</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected(($filters['directorate_id'] ?? '') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        @endif
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($manager)<a href="{{ route('internal-audit.engagements.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Plan an audit</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Audit</th><th>Title</th><th>Unit</th><th>When</th><th>Lead</th><th class="text-right">Findings open</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($engagements as $e)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('internal-audit.engagements.show', $e) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $e->number }}</a></td>
                    <td class="min-w-48">{{ $e->title }}<div class="text-xs text-gray-500">{{ $e->kind->label() }}@if($e->programme) · {{ $e->programme->year }} programme @endif</div></td>
                    <td class="min-w-40">{{ $e->directorate?->name }}</td>
                    <td class="whitespace-nowrap">{{ $e->periodLabel() }}</td>
                    <td>{{ $e->lead?->name ?? '—' }}</td>
                    <td class="text-right tabular-nums">{{ $e->open_findings_count }} <span class="text-xs text-gray-500">of {{ $e->findings_count }}</span></td>
                    <td class="min-w-28"><span class="badge whitespace-normal {{ $e->status->badgeClasses() }}">{{ $e->status->label() }}</span>@if($e->isLate())<div><span class="badge bg-red-100 text-red-800">Late</span></div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No audits here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $engagements->links() }}</div>
    </section>
</x-app-layout>
