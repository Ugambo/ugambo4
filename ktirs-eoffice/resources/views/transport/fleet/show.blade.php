<x-app-layout :title="$vehicle->plate_number">
    <x-slot name="header">{{ $vehicle->plate_number }} · {{ trim($vehicle->make.' '.$vehicle->model) }}</x-slot>
    @include('transport.partials.nav')
    @php $s = $vehicle->status->value; @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $vehicle->fleet_no }}</span>
        <span class="badge {{ $vehicle->status->badgeClasses() }}">{{ $vehicle->status->label() }}</span>
        @if($s !== 'disposed' && $vehicle->serviceDue())<span @class(['badge', 'bg-red-100 text-red-800' => $vehicle->serviceOverdue(), 'bg-gold-100 text-gold-900' => ! $vehicle->serviceOverdue()])>Service {{ $vehicle->serviceOverdue() ? 'overdue' : 'due soon' }}</span>@endif
        @if($officer)<a href="{{ route('transport.fleet.edit', $vehicle) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="pencil" class="h-4 w-4" /> Edit details</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-3">
                    <div><dt class="text-gray-500">Kind</dt><dd>{{ $vehicle->kind->label() }}</dd></div>
                    <div><dt class="text-gray-500">Year · colour</dt><dd>{{ $vehicle->year ?? '—' }}{{ $vehicle->colour ? ' · '.$vehicle->colour : '' }}</dd></div>
                    <div><dt class="text-gray-500">Fuel · seats</dt><dd>{{ $vehicle->fuel_type->label() }}{{ $vehicle->seats ? ' · '.$vehicle->seats.' seats' : '' }}</dd></div>
                    <div><dt class="text-gray-500">Chassis number</dt><dd class="break-all">{{ $vehicle->chassis_number ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Engine number</dt><dd class="break-all">{{ $vehicle->engine_number ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Odometer</dt><dd>{{ number_format($vehicle->odometer) }} km</dd></div>
                    <div><dt class="text-gray-500">Attached to</dt><dd>{{ $vehicle->attachedTo() }}</dd></div>
                    <div><dt class="text-gray-500">Official vehicle of</dt><dd>{{ $vehicle->officer?->name ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Regular driver</dt><dd>{{ $vehicle->driver?->name ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Acquired</dt><dd>{{ $vehicle->acquired_on?->format('j M Y') ?? '—' }}@if($vehicle->age() !== null) <span class="text-xs text-gray-500">({{ number_format($vehicle->age(), 1) }} years)</span>@endif</dd></div>
                    <div><dt class="text-gray-500">Cost</dt><dd>{{ $vehicle->cost !== null ? '₦'.number_format((float) $vehicle->cost, 2) : '—' }}</dd></div>
                    <div><dt class="text-gray-500">Km per litre (last 12 months)</dt><dd>{{ $kmPerLitre !== null ? number_format($kmPerLitre, 1) : '—' }}</dd></div>
                    @if($vehicle->grounded_reason)<div class="sm:col-span-3"><dt class="text-gray-500">Grounded because</dt><dd class="whitespace-pre-line">{{ $vehicle->grounded_reason }}</dd></div>@endif
                    @if($vehicle->notes)<div class="sm:col-span-3"><dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $vehicle->notes }}</dd></div>@endif
                    @if($vehicle->disposed_on)<div class="border-t border-gray-100 pt-3 sm:col-span-3"><dt class="text-gray-500">Disposed of {{ $vehicle->disposed_on->format('j M Y') }} · {{ $vehicle->disposal_method?->label() }} · {{ $vehicle->disposer?->name }}</dt><dd class="whitespace-pre-line">{{ $vehicle->disposal_note }}</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Papers and service</h2></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach($papers as $p)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><span>{{ $p['label'] }}</span><span class="badge {{ $p['classes'] }}">{{ $p['state'] }}</span></li>
                    @endforeach
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><span>Service</span><span class="text-gray-700">{{ $vehicle->serviceLabel() }}</span></li>
                </ul>
            </section>

            <section class="card">
                <div class="card-header flex items-center justify-between"><h2 class="font-semibold">Recent trips</h2>
                    <a href="{{ route('transport.trips.index', ['status' => 'all', 'q' => $vehicle->plate_number]) }}" class="text-sm text-brand-700 hover:underline">All</a></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($trips as $t)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><span><a href="{{ route('transport.trips.show', $t) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $t->number }}</a> {{ $t->destination }}
                            <span class="text-xs text-gray-500">· {{ $t->requester->name }}, {{ $t->departs_at->format('j M Y') }}{{ $t->driver ? ' · '.$t->driver->name : '' }}{{ $t->km() !== null ? ' · '.number_format($t->km()).' km' : '' }}</span></span>
                            <span class="badge {{ $t->status->badgeClasses() }}">{{ $t->status->label() }}</span></li>
                    @empty
                        <li class="px-4 py-3 text-gray-500">No trips yet.</li>
                    @endforelse
                </ul>
            </section>

            <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
                <section class="card min-w-0">
                    <div class="card-header flex items-center justify-between"><h2 class="font-semibold">Fuel</h2>
                        <a href="{{ route('transport.fuel.index', ['vehicle' => $vehicle->id, 'from' => today()->subYear()->toDateString()]) }}" class="text-sm text-brand-700 hover:underline">All</a></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @forelse($fills as $f)
                            <li class="flex justify-between gap-2 px-4 py-2"><span>{{ $f->filled_on->format('j M Y') }}<span class="text-xs text-gray-500">{{ $f->odometer ? ' · '.number_format($f->odometer).' km' : '' }}</span></span>
                                <span class="tabular-nums">{{ number_format((float) $f->litres, 1) }} L · ₦{{ number_format((float) $f->amount) }}</span></li>
                        @empty
                            <li class="px-4 py-3 text-gray-500">No fuel recorded.</li>
                        @endforelse
                    </ul>
                </section>
                <section class="card min-w-0">
                    <div class="card-header flex items-center justify-between"><h2 class="font-semibold">Maintenance</h2>
                        <a href="{{ route('transport.jobs.index', ['vehicle' => $vehicle->id, 'status' => 'all']) }}" class="text-sm text-brand-700 hover:underline">All</a></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @forelse($jobs as $j)
                            <li class="flex justify-between gap-2 px-4 py-2"><span><a href="{{ route('transport.jobs.show', $j) }}" class="text-brand-700 hover:underline">{{ $j->kind->label() }}</a>
                                <span class="text-xs text-gray-500">· {{ $j->opened_on->format('j M Y') }}</span></span>
                                <span class="tabular-nums">{{ $j->isOpen() ? 'Open' : ($j->cost !== null ? '₦'.number_format((float) $j->cost) : 'Done') }}</span></li>
                        @empty
                            <li class="px-4 py-3 text-gray-500">No jobs recorded.</li>
                        @endforelse
                    </ul>
                </section>
            </div>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">History</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($vehicle->events->reverse() as $e)
                        <li class="flex gap-3 px-4 py-2.5"><span class="w-32 shrink-0 text-gray-500">{{ $e->created_at->format('j M Y, H:i') }}</span>
                            <div class="min-w-0"><span class="font-medium">{{ $e->actionLabel() }}</span>
                                @if($e->note)<div class="whitespace-pre-line text-gray-700">{{ $e->note }}</div>@endif
                                <div class="text-xs text-gray-500">{{ $e->user->name }}</div></div></li>
                    @endforeach
                </ol>
            </section>
        </div>

        @if($officer && $s !== 'disposed')
            <aside class="order-first min-w-0 space-y-4 lg:order-none">
                <form method="POST" action="{{ route('transport.fleet.papers', $vehicle) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Papers renewed</p>
                    <select name="paper" aria-label="Paper" class="form-input">@foreach($papers as $p)<option value="{{ $p['col'] }}">{{ $p['label'] }}</option>@endforeach</select>
                    <label for="expires_on" class="form-label">New expiry date</label>
                    <input id="expires_on" name="expires_on" type="date" required min="{{ today()->addDay()->toDateString() }}" class="form-input">
                    @error('expires_on')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="note" maxlength="1000" placeholder="Receipt or certificate number, amount (optional)" aria-label="Note" class="form-input">
                    <button class="btn-primary btn-sm">Record</button>
                </form>

                <form method="POST" action="{{ route('transport.jobs.store') }}" class="card card-body space-y-2 text-sm">@csrf
                    <input type="hidden" name="fleet_vehicle_id" value="{{ $vehicle->id }}">
                    <p class="font-semibold">Into the workshop</p>
                    <select name="kind" aria-label="Kind of job" class="form-input">@foreach($jobKinds as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                    <textarea name="description" rows="2" required maxlength="2000" placeholder="What is to be done" aria-label="Description" class="form-input"></textarea>
                    <input name="workshop" maxlength="255" placeholder="Workshop or mechanic" aria-label="Workshop" class="form-input">
                    <div class="grid grid-cols-2 gap-2">
                        <input name="opened_on" type="date" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" aria-label="Date" class="form-input">
                        <input name="odometer" type="number" min="0" value="{{ $vehicle->odometer }}" aria-label="Odometer" class="form-input">
                    </div>
                    <label class="flex items-center gap-2"><input type="checkbox" name="off_road" value="1" checked class="rounded border-gray-300"> Off the road until it is done</label>
                    <button class="btn-secondary btn-sm">Open a job</button>
                </form>

                <form method="POST" action="{{ route('transport.fleet.attach', $vehicle) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Attach</p>
                    <select name="department_id" aria-label="Unit" class="form-input"><option value="">Unit…</option>
                        @foreach($units as $u)<option value="{{ $u->id }}" @selected($vehicle->department_id === $u->id)>{{ $u->name }} ({{ $u->directorate?->abbreviation }})</option>@endforeach</select>
                    <select name="directorate_id" aria-label="Department" class="form-input"><option value="">or department (blank: the pool)</option>
                        @foreach($directorates as $d)<option value="{{ $d->id }}" @selected(! $vehicle->department_id && $vehicle->directorate_id === $d->id)>{{ $d->name }}</option>@endforeach</select>
                    <select name="assigned_user_id" aria-label="Official vehicle of" class="form-input"><option value="">Official vehicle of nobody</option>
                        @foreach($people as $p)<option value="{{ $p->id }}" @selected($vehicle->assigned_user_id === $p->id)>{{ $p->name }} ({{ $p->staff_id }})</option>@endforeach</select>
                    <select name="driver_id" aria-label="Regular driver" class="form-input"><option value="">No regular driver</option>
                        @foreach($driverChoices as $d)<option value="{{ $d['id'] }}" @selected($vehicle->driver_id === $d['id'])>{{ $d['name'] }}</option>@endforeach</select>
                    @error('driver_id')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="note" maxlength="1000" placeholder="Note (optional)" aria-label="Note" class="form-input">
                    <button class="btn-secondary btn-sm">Save</button>
                </form>

                <form method="POST" action="{{ route('transport.fleet.status', $vehicle) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $s === 'grounded' ? 'Back on the road' : 'Ground the vehicle' }}</p>
                    <textarea name="note" rows="2" maxlength="1000" placeholder="{{ $s === 'grounded' ? 'What was put right (optional)' : 'Why (unsafe, papers missing, awaiting a decision)' }}" aria-label="Note" class="form-input"></textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button name="action" value="{{ $s === 'grounded' ? 'restore' : 'ground' }}" class="btn-secondary btn-sm">{{ $s === 'grounded' ? 'Back on the road' : 'Ground' }}</button>
                </form>

                <form method="POST" action="{{ route('transport.fleet.odometer', $vehicle) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Correct the odometer</p>
                    <input name="odometer" type="number" min="0" required value="{{ $vehicle->odometer }}" aria-label="Odometer" class="form-input">
                    <input name="reason" required maxlength="1000" placeholder="Why (wrong entry, new meter)" aria-label="Reason" class="form-input">
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Correct</button>
                </form>

                @if($manager)
                    <form method="POST" action="{{ route('transport.fleet.dispose', $vehicle) }}" class="card card-body space-y-2 text-sm" onsubmit="return confirm('Dispose of {{ $vehicle->plate_number }}? It stays in the records but leaves the fleet.')">@csrf
                        <p class="font-semibold">Dispose of</p>
                        <select name="method" aria-label="How" class="form-input">@foreach($methods as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                        @error('method')<p class="form-error">{{ $message }}</p>@enderror
                        <input name="disposed_on" type="date" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" aria-label="Date" class="form-input">
                        <textarea name="disposal_note" rows="2" required maxlength="2000" placeholder="Approval (memo or board reference) and any proceeds" aria-label="Approval and proceeds" class="form-input"></textarea>
                        @error('disposal_note')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Dispose of</button>
                    </form>
                @endif
            </aside>
        @endif
    </div>
</x-app-layout>
