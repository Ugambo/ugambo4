@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Assessments">
    <x-slot name="header">Assessments</x-slot>
    @include('tax-admin.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-8">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, taxpayer or TIN" class="form-input"></div>
        <div><label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input"><option value="">All</option>@foreach($statuses as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="head" class="form-label">Tax</label>
            <select id="head" name="head" class="form-input"><option value="">All</option>@foreach($heads as $h)<option value="{{ $h->id }}" @selected((int) ($filters['head'] ?? 0) === $h->id)>{{ $h->name }}</option>@endforeach</select></div>
        <div><label for="office" class="form-label">Office</label>
            <select id="office" name="office" class="form-input"><option value="">All</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) ($filters['office'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" min="2000" max="2100" value="{{ $filters['year'] ?? '' }}" class="form-input"></div>
        <div class="flex items-end"><label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="overdue" value="1" @checked($filters['overdue'] ?? false) class="rounded border-gray-300"> Overdue</label></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-1">
            <button class="btn-secondary">Show</button>
        </div>
        @if($canAdd)<div class="col-span-2 lg:col-span-8"><a href="{{ route('tax-admin.assessments.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Raise an assessment</a></div>@endif
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Assessment</th><th>Taxpayer</th><th>Tax · year</th><th>Office</th><th class="text-right">Amount</th><th class="text-right">Balance</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($assessments as $a)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('tax-admin.assessments.show', $a) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $a->number }}</a><div class="text-xs text-gray-500">{{ $a->kind->label() }}</div></td>
                    <td>{{ $a->taxpayer->name }}<div class="font-mono text-xs text-gray-500">{{ $a->taxpayer->tin }}</div></td>
                    <td>{{ $a->taxHead->name }}<div class="text-xs text-gray-500">{{ $a->year }}</div></td>
                    <td>{{ $a->office->name }}</td>
                    <td class="text-right tabular-nums">{{ $n($a->amount) }}</td>
                    <td class="text-right tabular-nums">{{ $a->status->isStanding() ? $n($a->balance()) : '—' }}@if($a->due_on && $a->status->isStanding())<div class="text-xs text-gray-500">due {{ $a->due_on->format('j M Y') }}</div>@endif</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $a->status->badgeClasses() }}">{{ $a->status->label() }}</span>@if($a->isOverdue()) <span class="badge bg-red-100 text-red-800">Overdue</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No assessments match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $assessments->links() }}</div>
    </section>
</x-app-layout>
