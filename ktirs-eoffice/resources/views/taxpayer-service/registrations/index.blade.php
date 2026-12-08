<x-app-layout title="Taxpayer registration (TMS)">
    <x-slot name="header">Taxpayer registration (records of TMS registration)</x-slot>
    @include('taxpayer-service.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, name, RC number, TIN or phone" class="form-input"></div>
        <div><label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input"><option value="open" @selected($filters['status'] === 'open')>Being processed</option><option value="all" @selected($filters['status'] === 'all')>All</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="type" class="form-label">Kind</label>
            <select id="type" name="type" class="form-input"><option value="">Any</option>
                @foreach($types as $v => $l)<option value="{{ $v }}" @selected(($filters['type'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($canAdd)<a href="{{ route('taxpayer-service.registrations.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Record a registration</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Record</th><th>Applicant</th><th>Received at · tax office</th><th>TIN</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($regs as $r)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('taxpayer-service.registrations.show', $r) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $r->number }}</a><div class="text-xs text-gray-500">received {{ $r->received_on->format('j M Y') }}</div></td>
                    <td>{{ $r->name }}<div class="text-xs text-gray-500">{{ $r->type->label() }}{{ $r->rc_number ? ' · '.$r->rc_number : '' }}</div></td>
                    <td>{{ $r->officeName() }}<div class="text-xs text-gray-500">{{ $r->taxOffice->name }}</div></td>
                    <td class="whitespace-nowrap font-mono text-xs">{{ $r->tin ?? '—' }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span>@if($r->isOverdue())<div class="text-xs font-medium text-red-700">overdue</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">No registrations match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $regs->links() }}</div>
    </section>
</x-app-layout>
