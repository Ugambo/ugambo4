<x-app-layout title="Fleet">
    <x-slot name="header">Fleet register</x-slot>
    @include('transport.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Plate, fleet number, make, chassis, driver" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="fleet" @selected($filters['status'] === 'fleet')>In the fleet</option>
                <option value="papers" @selected($filters['status'] === 'papers')>Papers to renew</option>
                <option value="service" @selected($filters['status'] === 'service')>Service due</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All, disposed included</option></select></div>
        <div><label for="kind" class="form-label">Kind</label>
            <select id="kind" name="kind" class="form-input"><option value="">Any</option>
                @foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($officer)<a href="{{ route('transport.fleet.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Add a vehicle</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Plate</th><th>Vehicle</th><th>Attached to</th><th>Driver</th><th class="text-right">Odometer</th><th>Papers and service</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($vehicles as $v)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('transport.fleet.show', $v) }}" class="font-medium text-brand-700 hover:underline">{{ $v->plate_number }}</a><div class="font-mono text-xs text-gray-500">{{ $v->fleet_no }}</div></td>
                    <td class="min-w-40">{{ trim($v->make.' '.$v->model) }}<div class="text-xs text-gray-500">{{ $v->kind->label() }}@if($v->year) · {{ $v->year }}@endif</div></td>
                    <td class="min-w-40">{{ $v->attachedTo() }}@if($v->officer)<div class="text-xs text-gray-500">{{ $v->officer->name }}</div>@endif</td>
                    <td>{{ $v->driver?->name ?? '—' }}</td>
                    <td class="text-right tabular-nums">{{ number_format($v->odometer) }}</td>
                    <td class="min-w-40 text-xs">
                        @php $renew = $v->papersToRenew(); $expired = $v->expiredPapers(); @endphp
                        @if($expired)<div class="font-medium text-red-700">{{ implode(', ', $expired) }} expired</div>@endif
                        @if(array_diff($renew, $expired))<div class="text-gold-900">{{ implode(', ', array_diff($renew, $expired)) }} expiring</div>@endif
                        @if($v->serviceDue())<div @class(['text-red-700' => $v->serviceOverdue(), 'text-gold-900' => ! $v->serviceOverdue()])>Service {{ $v->serviceOverdue() ? 'overdue' : 'due soon' }}</div>@endif
                        @if(! $renew && ! $v->serviceDue())<span class="text-gray-500">In order</span>@endif
                    </td>
                    <td class="whitespace-nowrap"><span class="badge {{ $v->status->badgeClasses() }}">{{ $v->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No vehicles match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <p class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">{{ $vehicles->count() }} vehicle(s).</p>
    </section>
</x-app-layout>
