@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Offences">
    <x-slot name="header">Road offences and fines</x-slot>
    @include('road-taxes.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-8">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Ticket, plate or offender" class="form-input"></div>
        <div><label for="offence" class="form-label">Offence</label>
            <select id="offence" name="offence" class="form-input"><option value="">All</option>@foreach($offences as $v => $l)<option value="{{ $v }}" @selected(($filters['offence'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="status" class="form-label">Fine</label>
            <select id="status" name="status" class="form-input"><option value="">All</option>@foreach($statuses as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="office" class="form-label">Office</label>
            <select id="office" name="office" class="form-input"><option value="">All</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) ($filters['office'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="form-input"></div>
        <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="form-input"></div>
        <div class="flex items-end"><label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="held" value="1" @checked($filters['held'] ?? false) class="rounded border-gray-300"> Vehicle held</label></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-8">
            <button class="btn-secondary">Show</button>
            @if($canBook)<a href="{{ route('road-taxes.offences.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Book an offence</a>@endif
            <span class="ml-auto self-center text-sm text-gray-700">
                @foreach($statuses as $v => $l)@if(isset($totals[$v]))<span class="mr-3 whitespace-nowrap">{{ $l }}: {{ $totals[$v]->n }} ({{ $n($totals[$v]->total) }})</span>@endif @endforeach
            </span>
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Ticket</th><th>Offence</th><th>Plate · offender</th><th>Office</th><th class="text-right">Fine</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($tickets as $t)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('road-taxes.offences.show', $t) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $t->number }}</a><div class="text-xs text-gray-500">{{ $t->offence_on->format('j M Y') }}</div></td>
                    <td>{{ $t->offence->label() }}<div class="text-xs text-gray-500">{{ $t->location }}</div></td>
                    <td><span class="font-mono">{{ $t->plate_number ?? '—' }}</span><div class="text-xs text-gray-500">{{ $t->offender_name }}</div></td>
                    <td>{{ $t->office?->name }}</td>
                    <td class="text-right tabular-nums">{{ $n($t->fine) }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $t->status->badgeClasses() }}">{{ $t->status->label() }}</span>@if($t->isHeld()) <span class="badge bg-red-100 text-red-800">Held</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No offences match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $tickets->links() }}</div>
    </section>
</x-app-layout>
