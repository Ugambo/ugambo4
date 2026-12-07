@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Objections">
    <x-slot name="header">Objections to assessments</x-slot>
    @include('tax-admin.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Objection, assessment or taxpayer" class="form-input"></div>
        <div class="col-span-2 lg:col-span-1"><label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input"><option value="open" @selected($filters['status'] === 'open')>Open</option><option value="" @selected($filters['status'] === '')>All</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="flex items-end"><button class="btn-secondary">Show</button></div>
    </form>
    <p class="mb-3 text-sm text-gray-600">Objections are recorded from the assessment they dispute.</p>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Objection</th><th>Taxpayer</th><th>Assessment</th><th class="text-right">Assessed</th><th class="text-right">Disputed</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($objections as $o)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('tax-admin.objections.show', $o) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $o->number }}</a><div class="text-xs text-gray-500">received {{ $o->received_on->format('j M Y') }}</div></td>
                    <td>{{ $o->assessment->taxpayer->name }}</td>
                    <td><span class="font-mono text-xs">{{ $o->assessment->number }}</span><div class="text-xs text-gray-500">{{ $o->assessment->taxHead->name }} {{ $o->assessment->year }}</div></td>
                    <td class="text-right tabular-nums">{{ $n($o->assessment->amount) }}</td>
                    <td class="text-right tabular-nums">{{ $o->amount_disputed !== null ? $n($o->amount_disputed) : '—' }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $o->status->badgeClasses() }}">{{ $o->status->label() }}</span>@if($o->late) <span class="badge bg-orange-100 text-orange-800">Late</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No objections match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $objections->links() }}</div>
    </section>
</x-app-layout>
