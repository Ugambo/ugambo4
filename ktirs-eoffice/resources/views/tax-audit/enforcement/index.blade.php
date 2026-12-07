@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Enforcement">
    <x-slot name="header">Compliance visits and enforcement</x-slot>
    @include('tax-audit.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-7">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Business, TIN, address or number" class="form-input"></div>
        <div><label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input"><option value="open" @selected($filters['status'] === 'open')>Open (incl. legal)</option><option value="all" @selected($filters['status'] === 'all')>All</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="finding" class="form-label">Found</label>
            <select id="finding" name="finding" class="form-input"><option value="">Anything</option>@foreach($findings as $v => $l)<option value="{{ $v }}" @selected(($filters['finding'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="office" class="form-label">Office</label>
            <select id="office" name="office" class="form-input"><option value="">All</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) ($filters['office'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div class="flex items-end"><label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="due" value="1" @checked($filters['due'] ?? false) class="rounded border-gray-300"> Follow-up due</label></div>
        <div class="flex flex-wrap items-end gap-2"><button class="btn-secondary">Show</button>@if($canCreate)<a href="{{ route('tax-audit.enforcement.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Record a visit</a>@endif</div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Case</th><th>Business</th><th>Found</th><th>Officer</th><th>Status</th><th>Follow up</th><th class="text-right">Outstanding</th></tr></thead>
            <tbody>
            @forelse($cases as $c)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('tax-audit.enforcement.show', $c) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $c->number }}</a><div class="text-xs text-gray-500">Visited {{ $c->visited_on->format('j M Y') }}</div></td>
                    <td>{{ $c->business_name }}<div class="text-xs text-gray-500">{{ $c->address }}@if($c->office) · {{ $c->office->name }}@endif</div></td>
                    <td>{{ $c->finding->label() }}</td>
                    <td>{{ $c->officer?->name ?? '—' }}</td>
                    <td><span class="badge {{ $c->status->badgeClasses() }}">{{ $c->status->label() }}</span></td>
                    <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $c->isFollowUpDue()])>{{ $c->follow_up_on?->format('j M Y') ?? '—' }}</td>
                    <td class="text-right">{{ (float) $c->amount_demanded > 0 ? $n($c->outstanding()) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No cases match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $cases->links() }}</div>
    </section>
</x-app-layout>
