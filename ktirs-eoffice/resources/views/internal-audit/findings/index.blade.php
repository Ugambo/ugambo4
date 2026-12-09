<x-app-layout title="Audit findings">
    <x-slot name="header">Audit findings</x-slot>
    @include('internal-audit.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number or title" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="mine" @selected($filters['status'] === 'mine')>For me or my department</option>
                <option value="open" @selected($filters['status'] === 'open')>All open</option>
                <option value="overdue" @selected($filters['status'] === 'overdue')>Overdue</option>
                @if($auditor)<option value="to_verify" @selected($filters['status'] === 'to_verify')>Reported done, to verify</option>@endif
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        <div><label for="risk" class="form-label">Risk</label>
            <select id="risk" name="risk" class="form-input"><option value="">Any</option>@foreach($risks as $v => $l)<option value="{{ $v }}" @selected(($filters['risk'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        @if($units->isNotEmpty())
            <div><label for="directorate_id" class="form-label">Unit</label>
                <select id="directorate_id" name="directorate_id" class="form-input"><option value="">Any</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected(($filters['directorate_id'] ?? '') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        @endif
        <div class="flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($auditor)<a href="{{ route('internal-audit.findings.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Record</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Finding</th><th>Title</th><th>Unit</th><th>Risk</th><th>Owner</th><th>Due</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($findings as $f)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('internal-audit.findings.show', $f) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $f->number }}</a></td>
                    <td class="min-w-48">{{ $f->title }}@if($f->engagement)<div class="text-xs text-gray-500">{{ $f->engagement->title }}</div>@endif</td>
                    <td class="min-w-40">{{ $f->directorate?->name }}</td>
                    <td><span class="badge {{ $f->risk->badgeClasses() }}">{{ $f->risk->label() }}</span></td>
                    <td>{{ $f->owner?->name ?? '—' }}</td>
                    <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $f->isOverdue()])>{{ ($f->target_on ?? $f->response_due_on)?->format('j M Y') }}<div class="text-xs text-gray-500">{{ $f->target_on ? 'Action' : 'Response' }}</div></td>
                    <td class="min-w-36"><span class="badge whitespace-normal {{ $f->status->badgeClasses() }}">{{ $f->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No findings here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $findings->links() }}</div>
    </section>
</x-app-layout>
