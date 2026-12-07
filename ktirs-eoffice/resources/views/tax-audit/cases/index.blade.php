@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Audit cases">
    <x-slot name="header">Audit cases</x-slot>
    @include('tax-audit.partials.nav')

    <div class="mb-4 flex flex-wrap gap-2 text-sm">
        @foreach(\App\Enums\AuditStatus::cases() as $s)
            <a href="{{ route('tax-audit.cases.index', ['status' => $s->value]) }}" class="badge {{ $s->badgeClasses() }} hover:underline">{{ $s->label() }}: {{ $counts[$s->value] ?? 0 }}</a>
        @endforeach
    </div>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-7">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Taxpayer, TIN or case number" class="form-input"></div>
        <div><label for="status" class="form-label">Stage</label>
            <select id="status" name="status" class="form-input"><option value="">All</option><option value="open" @selected(($filters['status'] ?? '') === 'open')>All open</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="lead" class="form-label">Lead</label>
            <select id="lead" name="lead" class="form-input"><option value="">Anyone</option>@foreach($leads as $u)<option value="{{ $u->id }}" @selected((int) ($filters['lead'] ?? 0) === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div><label for="office" class="form-label">Office</label>
            <select id="office" name="office" class="form-input"><option value="">All</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) ($filters['office'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div class="flex items-end"><label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="mine" value="1" @checked($filters['mine'] ?? false) class="rounded border-gray-300"> My cases</label></div>
        <div class="flex flex-wrap items-end gap-2"><button class="btn-secondary">Show</button>@if($isManager)<a href="{{ route('tax-audit.cases.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Open a case</a>@endif</div>
    </form>

    <section class="card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Case</th><th>Taxpayer</th><th>Period</th><th>Lead</th><th>Stage</th><th class="text-right">Assessed</th><th class="text-right">Collected</th></tr></thead>
                <tbody>
                @forelse($cases as $c)
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('tax-audit.cases.show', $c) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $c->number }}</a><div class="text-xs text-gray-500">{{ $c->audit_type->label() }}</div></td>
                        <td>{{ $c->taxpayer_name }}<div class="text-xs text-gray-500">{{ $c->tin ? 'TIN '.$c->tin : 'No TIN' }} · {{ $c->office?->name ?? 'No office' }}</div></td>
                        <td class="whitespace-nowrap">{{ $c->periodLabel() }}</td>
                        <td>{{ $c->lead?->name ?? '—' }}</td>
                        <td><span class="badge {{ $c->status->badgeClasses() }}">{{ $c->status->label() }}</span>
                            @if($c->status === \App\Enums\AuditStatus::FindingsIssued && $c->response_due_on?->isPast())<div class="text-xs text-red-700">Response overdue</div>@endif</td>
                        <td class="text-right">{{ $c->assessed_total > 0 ? $n($c->assessed_total) : '—' }}</td>
                        <td class="text-right">{{ $c->collected_total > 0 ? $n($c->collected_total) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-6 text-center text-gray-500">No audit cases match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3">{{ $cases->links() }}</div>
    </section>
</x-app-layout>
