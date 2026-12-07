<x-app-layout :title="$trip->number">
    <x-slot name="header">Vehicle request: {{ $trip->destination }}</x-slot>
    @include('transport.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $trip->number }}</span>
        <span class="badge {{ $trip->status->badgeClasses() }}">{{ $trip->status->label() }}</span>
        @if($trip->isOverdueReturn())<span class="badge bg-red-100 text-red-800">Should be back by now</span>@endif
        @if($canPrint)
            <a href="{{ route('transport.trips.authority', $trip) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="document" class="h-4 w-4" /> Trip authority</a>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Asked by</dt><dd>{{ $trip->requester->name }} <span class="text-xs text-gray-500">({{ $trip->requester->staff_id }})</span>
                        <div class="text-xs text-gray-500">{{ $trip->unitName() }}</div>
                        @if($trip->created_by !== $trip->requester_id)<div class="text-xs text-gray-500">Logged by {{ $trip->creator->name }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">When</dt><dd>{{ $trip->period() }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Where to</dt><dd>{{ $trip->destination }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">What for</dt><dd class="whitespace-pre-line">{{ $trip->purpose }}</dd></div>
                    <div><dt class="text-gray-500">Passengers</dt><dd>{{ $trip->passengers }}@if($trip->passenger_names)<div class="whitespace-pre-line text-gray-700">{{ $trip->passenger_names }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Approval</dt><dd>
                        @if($trip->status->value === 'pending_approval')Waiting for {{ $trip->approver?->name ?? '—' }}
                        @elseif($trip->decider){{ $trip->status->value === 'rejected' ? 'Not approved' : 'Approved' }} by {{ $trip->decider->name }}, {{ $trip->decided_at->format('j M Y, g:i a') }}
                        @elseif($trip->decided_at)No approval needed
                        @else —@endif
                        @if($trip->decision_note && $trip->decider)<div class="whitespace-pre-line text-gray-700">{{ $trip->decision_note }}</div>@endif</dd></div>
                    @if($trip->vehicle)
                        <div class="border-t border-gray-100 pt-3"><dt class="text-gray-500">Vehicle</dt><dd>
                            @if($officer)<a href="{{ route('transport.fleet.show', $trip->vehicle) }}" class="text-brand-700 hover:underline">{{ $trip->vehicle->label() }}</a>@else{{ $trip->vehicle->label() }}@endif
                            @if($trip->vehicle->colour)<span class="text-xs text-gray-500"> · {{ $trip->vehicle->colour }}</span>@endif</dd></div>
                        <div class="border-t border-gray-100 pt-3"><dt class="text-gray-500">Driver</dt><dd>{{ $trip->driver?->name ?? '—' }}@if($trip->driver?->phone)<div class="text-xs text-gray-500">{{ $trip->driver->phone }}</div>@endif</dd></div>
                        <div class="sm:col-span-2"><dt class="text-gray-500">Allocated by</dt><dd>{{ $trip->allocator?->name }}, {{ $trip->allocated_at?->format('j M Y, g:i a') }}
                            @if($trip->allocation_note)<div class="whitespace-pre-line text-gray-700">{{ $trip->allocation_note }}</div>@endif</dd></div>
                    @endif
                    @if($trip->status->value === 'completed')
                        <div class="border-t border-gray-100 pt-3"><dt class="text-gray-500">Back</dt><dd>{{ $trip->returned_at->format('D j M Y, g:i a') }}</dd></div>
                        <div class="border-t border-gray-100 pt-3"><dt class="text-gray-500">Odometer</dt><dd>{{ number_format($trip->odometer_out) }} → {{ number_format($trip->odometer_in) }} km <strong>({{ number_format($trip->km()) }} km)</strong></dd></div>
                        <div class="sm:col-span-2"><dt class="text-gray-500">Closed by</dt><dd>{{ $trip->completer?->name }}@if($trip->completion_note)<div class="whitespace-pre-line text-gray-700">{{ $trip->completion_note }}</div>@endif</dd></div>
                    @endif
                    @if($trip->status->value === 'cancelled')
                        <div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Cancelled by {{ $trip->canceller?->name }}</dt><dd class="whitespace-pre-line">{{ $trip->cancel_reason }}</dd></div>
                    @endif
                </dl>
            </section>

            @if($trip->fuel->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Fuel bought on this trip</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($trip->fuel as $f)
                            <li class="flex justify-between gap-2 px-4 py-2"><span>{{ $f->filled_on->format('j M Y') }} · {{ $f->station ?? '—' }}</span><span class="tabular-nums">{{ number_format((float) $f->litres, 1) }} L · ₦{{ number_format((float) $f->amount, 2) }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($canApprove)
                <form method="POST" action="{{ route('transport.trips.approve', $trip) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Approve</p>
                    <input name="note" maxlength="1000" placeholder="Note (optional)" aria-label="Note" class="form-input">
                    <button class="btn-primary btn-sm"><x-icon name="check" class="h-4 w-4" /> Approve</button>
                </form>
                <form method="POST" action="{{ route('transport.trips.reject', $trip) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Do not approve</p>
                    <textarea name="reason" rows="2" required maxlength="1000" placeholder="Why" aria-label="Reason" class="form-input"></textarea>
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Do not approve</button>
                </form>
            @endif

            @if($officer && in_array($trip->status->value, ['approved', 'allocated'], true))
                <form method="POST" action="{{ route('transport.trips.allocate', $trip) }}" class="card card-body space-y-2 text-sm" x-data="{ drivers: @js($vehicles->pluck('driver_id', 'id')) }">@csrf
                    <p class="font-semibold">{{ $trip->vehicle ? 'Change the vehicle or driver' : 'Allocate a vehicle and driver' }}</p>
                    <select name="fleet_vehicle_id" required aria-label="Vehicle" class="form-input" x-on:change="if (drivers[$event.target.value]) $refs.driver.value = drivers[$event.target.value]">
                        <option value="">Vehicle…</option>
                        @foreach($vehicles as $v)<option value="{{ $v['id'] }}" @disabled($v['blocked']) @selected((int) old('fleet_vehicle_id', $trip->fleet_vehicle_id) === $v['id'])>{{ $v['label'] }}</option>@endforeach</select>
                    @error('fleet_vehicle_id')<p class="form-error">{{ $message }}</p>@enderror
                    <select name="driver_id" required aria-label="Driver" class="form-input" x-ref="driver"><option value="">Driver…</option>
                        @foreach($drivers as $d)<option value="{{ $d['id'] }}" @disabled($d['blocked']) @selected((int) old('driver_id', $trip->driver_id) === $d['id'])>{{ $d['label'] }}</option>@endforeach</select>
                    @error('driver_id')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="note" maxlength="1000" placeholder="Note for the driver (optional)" aria-label="Note" class="form-input">
                    <p class="text-xs text-gray-500">Pool vehicles are listed first. Vehicles already out at this time, or with expired papers, cannot be chosen.</p>
                    <button class="btn-primary btn-sm">{{ $trip->vehicle ? 'Change' : 'Allocate' }}</button>
                </form>
            @endif

            @if($canComplete)
                <form method="POST" action="{{ route('transport.trips.complete', $trip) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Vehicle back: close the trip</p>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="odometer_out" class="form-label">Odometer out (km)</label><input id="odometer_out" name="odometer_out" type="number" min="0" required value="{{ old('odometer_out', $trip->vehicle?->odometer) }}" class="form-input"></div>
                        <div><label for="odometer_in" class="form-label">Odometer in (km)</label><input id="odometer_in" name="odometer_in" type="number" min="0" required value="{{ old('odometer_in') }}" class="form-input"></div>
                    </div>
                    @error('odometer_in')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="returned_at" class="form-label">Back on</label>
                    <input id="returned_at" name="returned_at" type="datetime-local" required value="{{ old('returned_at', now()->format('Y-m-d\TH:i')) }}" class="form-input">
                    @error('returned_at')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="note" maxlength="1000" placeholder="Anything to report (optional)" aria-label="Note" class="form-input">
                    <button class="btn-primary btn-sm">Close the trip</button>
                </form>
            @endif

            @if($canCancel)
                <form method="POST" action="{{ route('transport.trips.cancel', $trip) }}" class="card card-body space-y-2 text-sm" onsubmit="return confirm('Cancel this request?')">@csrf
                    <p class="font-semibold">Cancel the request</p>
                    <input name="reason" required maxlength="1000" placeholder="Why" aria-label="Reason" class="form-input">
                    <button class="btn-secondary btn-sm">Cancel the request</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
