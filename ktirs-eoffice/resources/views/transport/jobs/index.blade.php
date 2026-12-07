<x-app-layout title="Maintenance">
    <x-slot name="header">Maintenance</x-slot>
    @include('transport.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <form method="GET" class="card grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-4">
                <div><label for="status" class="form-label">Show</label>
                    <select id="status" name="status" class="form-input">
                        <option value="open" @selected($filters['status'] === 'open')>Open jobs</option>
                        <option value="done" @selected($filters['status'] === 'done')>Closed jobs</option>
                        <option value="all" @selected($filters['status'] === 'all')>All</option></select></div>
                <div><label for="kind" class="form-label">Kind</label>
                    <select id="kind" name="kind" class="form-input"><option value="">Any</option>
                        @foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
                <div><label for="vehicle" class="form-label">Vehicle</label>
                    <select id="vehicle" name="vehicle" class="form-input"><option value="">All</option>
                        @foreach($vehicles as $v)<option value="{{ $v->id }}" @selected((int) ($filters['vehicle'] ?? 0) === $v->id)>{{ $v->plate_number }}</option>@endforeach</select></div>
                <div class="flex items-end"><button class="btn-secondary">Show</button></div>
            </form>

            <section class="card">
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Job</th><th>Vehicle</th><th>What</th><th>Workshop</th><th>Opened</th><th class="text-right">Cost (₦)</th></tr></thead>
                    <tbody>
                    @forelse($jobs as $j)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('transport.jobs.show', $j) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $j->number }}</a></td>
                            <td><a href="{{ route('transport.fleet.show', $j->vehicle) }}" class="text-brand-700 hover:underline">{{ $j->vehicle->plate_number }}</a></td>
                            <td class="min-w-48">{{ $j->kind->label() }}<div class="line-clamp-2 text-xs text-gray-500">{{ $j->description }}</div></td>
                            <td class="text-sm">{{ $j->workshop ?? '—' }}</td>
                            <td class="whitespace-nowrap text-sm">{{ $j->opened_on->format('j M Y') }}
                                <div class="text-xs text-gray-500">{{ $j->isOpen() ? $j->days().' day(s) so far'.($j->off_road ? ', off the road' : '') : 'Closed '.$j->closed_on->format('j M Y') }}</div></td>
                            <td class="text-right tabular-nums">{{ $j->cost !== null ? number_format((float) $j->cost, 2) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-gray-500">No jobs here.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                <div class="px-4 py-3">{{ $jobs->links() }}</div>
            </section>
        </div>

        @if($officer)
            <form method="POST" action="{{ route('transport.jobs.store') }}" class="card card-body order-first min-w-0 space-y-2 text-sm lg:order-none">@csrf
                <p class="font-semibold">Open a job</p>
                <select name="fleet_vehicle_id" required aria-label="Vehicle" class="form-input"><option value="">Vehicle…</option>
                    @foreach($vehicles as $v)<option value="{{ $v->id }}" @selected((int) old('fleet_vehicle_id', $filters['vehicle'] ?? 0) === $v->id)>{{ $v->plate_number }} — {{ trim($v->make.' '.$v->model) }}</option>@endforeach</select>
                @error('fleet_vehicle_id')<p class="form-error">{{ $message }}</p>@enderror
                <select name="kind" aria-label="Kind of job" class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind') === $v)>{{ $l }}</option>@endforeach</select>
                <textarea name="description" rows="3" required maxlength="2000" placeholder="What is to be done" aria-label="Description" class="form-input">{{ old('description') }}</textarea>
                @error('description')<p class="form-error">{{ $message }}</p>@enderror
                <input name="workshop" maxlength="255" value="{{ old('workshop') }}" placeholder="Workshop or mechanic" aria-label="Workshop" class="form-input">
                <div class="grid grid-cols-2 gap-2">
                    <div><label for="opened_on" class="form-label">Date</label><input id="opened_on" name="opened_on" type="date" required max="{{ today()->toDateString() }}" value="{{ old('opened_on', today()->toDateString()) }}" class="form-input"></div>
                    <div><label for="odometer" class="form-label">Odometer</label><input id="odometer" name="odometer" type="number" min="0" value="{{ old('odometer') }}" class="form-input"></div>
                </div>
                @error('opened_on')<p class="form-error">{{ $message }}</p>@enderror
                <label class="flex items-center gap-2"><input type="checkbox" name="off_road" value="1" @checked(old('off_road', true)) class="rounded border-gray-300"> Off the road until it is done</label>
                <button class="btn-primary btn-sm">Open</button>
            </form>
        @endif
    </div>
</x-app-layout>
