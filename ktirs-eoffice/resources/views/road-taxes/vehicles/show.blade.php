@php
    use App\Enums\RoadPaperKind as K;
    use App\Models\Vehicle;
    $n = fn ($a) => '₦'.number_format((float) $a, 2);
    $hints = $fees[$vehicle->vehicle_type->value] ?? [];
@endphp
<x-app-layout :title="$vehicle->plate_number">
    <x-slot name="header">{{ $vehicle->plate_number }}</x-slot>
    @include('road-taxes.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="text-sm text-gray-600">{{ $vehicle->description() }} · {{ $vehicle->vehicle_type->label() }}</span>
        <span class="badge {{ $vehicle->status->badgeClasses() }}">{{ $vehicle->status->label() }}</span>
        <div class="ml-auto flex flex-wrap gap-2">
            @if($canEdit)<a href="{{ route('road-taxes.vehicles.edit', $vehicle) }}" class="btn-secondary btn-sm">Edit details</a>@endif
            @if($canWork)<a href="{{ route('road-taxes.offences.create', ['plate' => $vehicle->plate_number]) }}" class="btn-secondary btn-sm">Book an offence</a>@endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Owner</dt><dd class="font-medium">{{ $vehicle->owner_name }}</dd>
                        <dd>{{ collect([$vehicle->owner_phone, $vehicle->owner_address])->filter()->join(' · ') ?: '—' }}</dd>@if($vehicle->owner_tin)<dd class="text-gray-600">TIN {{ $vehicle->owner_tin }}</dd>@endif</div>
                    <div><dt class="text-gray-500">Office · registered</dt><dd>{{ $vehicle->office?->name ?? '—' }} · {{ $vehicle->registered_on?->format('j M Y') ?? 'date not known' }}</dd></div>
                    <div><dt class="text-gray-500">Chassis number</dt><dd class="break-all font-mono">{{ $vehicle->chassis_number ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Engine number</dt><dd class="break-all font-mono">{{ $vehicle->engine_number ?? '—' }}</dd></div>
                    @if($vehicle->note)<div class="sm:col-span-2"><dt class="text-gray-500">Note</dt><dd class="whitespace-pre-line">{{ $vehicle->note }}</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Papers issued</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Paper</th><th>Issued</th><th>Expires</th><th class="text-right">Fee</th><th>Office · receipt</th><th></th></tr></thead>
                    <tbody>
                    @forelse($vehicle->papers as $p)
                        <tr @class(['text-gray-400' => $p->cancelled_at])>
                            <td>{{ $p->kind->label() }}<div class="font-mono text-xs text-gray-500">{{ $p->number }}</div>
                                @if($p->kind->is(K::ChangeOfOwnership) && ($p->meta['previous_owner']['name'] ?? null))<div class="text-xs text-gray-500">From {{ $p->meta['previous_owner']['name'] }}</div>@endif
                                @if($p->cancelled_at)<div class="text-xs text-red-700">Cancelled: {{ $p->cancel_reason }}</div>@endif</td>
                            <td class="whitespace-nowrap">{{ $p->issued_on->format('j M Y') }}</td>
                            <td class="whitespace-nowrap">{{ $p->expires_on?->format('j M Y') ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ $n($p->amount) }}</td>
                            <td>{{ $p->office?->name }}<div class="text-xs text-gray-500">{{ $p->receipt_reference ?? '—' }}@if($p->agent) · {{ $p->agent->code }}@endif @if($p->source === 'import') · imported @endif</div></td>
                            <td class="text-right">
                                @if(! $p->cancelled_at && ($isManager || ($canEdit && $p->created_at->isToday())))
                                    <details class="text-left"><summary class="cursor-pointer text-xs text-red-700">Cancel</summary>
                                        <form method="POST" action="{{ route('road-taxes.papers.cancel', $p) }}" class="mt-2 w-56 space-y-2">@csrf
                                            <label for="reason_{{ $p->id }}" class="sr-only">Reason</label><input id="reason_{{ $p->id }}" name="reason" required maxlength="250" placeholder="Why?" class="form-input">
                                            <button class="btn-secondary btn-sm">Cancel the paper</button></form></details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-gray-500">No papers recorded.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>

                @if($canWork)
                    <form method="POST" action="{{ route('road-taxes.vehicles.papers', $vehicle) }}" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-4 text-sm sm:grid-cols-3"
                          x-data="{ kind: @js(old('kind', 'vehicle_licence')), hints: @js($hints),
                                    hint() { const f = this.hints[this.kind]; return f && f.amount !== null ? 'Blank = ₦' + Number(f.amount).toLocaleString('en-NG', {minimumFractionDigits: 2}) + (f.expires_on ? ', to ' + f.expires_on : '') : 'Not in the fee schedule: enter it'; } }">@csrf
                        <p class="font-semibold sm:col-span-3">Record a renewal or paper</p>
                        <div><label for="p_kind" class="form-label">Paper</label><select id="p_kind" name="kind" x-model="kind" class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                        <div><label for="p_office" class="form-label">Office</label><select id="p_office" name="revenue_centre_id" required class="form-input">@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) old('revenue_centre_id', $vehicle->revenue_centre_id) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
                        <div><label for="p_issued" class="form-label">Issued on</label><input id="p_issued" name="issued_on" type="date" required value="{{ old('issued_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input"></div>
                        <div><label for="p_amount" class="form-label">Fee (₦)</label><input id="p_amount" name="amount" type="number" step="0.01" min="0" value="{{ old('amount') }}" class="form-input"><p class="mt-1 text-xs text-gray-500" x-text="hint()"></p></div>
                        <div x-show="['vehicle_licence','roadworthiness','hackney_permit'].includes(kind)"><label for="p_expires" class="form-label">Expires (blank = by the schedule)</label><input id="p_expires" name="expires_on" type="date" value="{{ old('expires_on') }}" class="form-input"></div>
                        <div><label for="p_receipt" class="form-label">Receipt or payment reference</label><input id="p_receipt" name="receipt_reference" required value="{{ old('receipt_reference') }}" maxlength="100" class="form-input"></div>
                        <div><label for="p_agent" class="form-label">Agent (if any)</label><select id="p_agent" name="road_agent_id" class="form-input"><option value="">None</option>@foreach($agents as $a)<option value="{{ $a->id }}">{{ $a->label() }}</option>@endforeach</select></div>
                        <div><label for="p_number" class="form-label">Paper number (blank = next)</label><input id="p_number" name="number" value="{{ old('number') }}" maxlength="60" class="form-input"></div>
                        <template x-if="kind === 'change_of_ownership'">
                            <div class="grid grid-cols-1 gap-3 rounded-md border border-gray-200 p-3 sm:col-span-3 sm:grid-cols-2">
                                <div><label for="p_new_name" class="form-label">New owner</label><input id="p_new_name" name="new_owner_name" required value="{{ old('new_owner_name') }}" maxlength="200" class="form-input"></div>
                                <div><label for="p_new_phone" class="form-label">New owner's phone</label><input id="p_new_phone" name="new_owner_phone" value="{{ old('new_owner_phone') }}" maxlength="30" class="form-input"></div>
                                <div><label for="p_new_address" class="form-label">Address</label><input id="p_new_address" name="new_owner_address" value="{{ old('new_owner_address') }}" maxlength="255" class="form-input"></div>
                                <div><label for="p_new_tin" class="form-label">TIN</label><input id="p_new_tin" name="new_owner_tin" value="{{ old('new_owner_tin') }}" maxlength="30" class="form-input"></div>
                            </div>
                        </template>
                        <div class="sm:col-span-2"><label for="p_note" class="form-label">Note</label><input id="p_note" name="note" maxlength="250" value="{{ old('note') }}" class="form-input"></div>
                        <div class="flex items-end"><button class="btn-primary btn-sm">Record</button></div>
                    </form>
                @endif
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Offences</h2></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($vehicle->offences->sortByDesc('offence_on') as $t)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5">
                            <a href="{{ route('road-taxes.offences.show', $t) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $t->number }}</a>
                            <span>{{ $t->offence_on->format('j M Y') }} · {{ $t->offence->label() }}</span>
                            <span class="badge {{ $t->status->badgeClasses() }}">{{ $t->status->label() }}</span>
                            @if($t->isHeld())<span class="badge bg-red-100 text-red-800">Held</span>@endif
                            <span class="ml-auto tabular-nums">{{ $n($t->fine) }}</span>
                        </li>
                    @empty
                        <li class="px-4 py-4 text-gray-500">None booked.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <p class="mb-2 font-semibold">Papers in force</p>
                <dl class="space-y-2">
                    @foreach(\App\Services\RoadTax\RoadTaxReportService::expiringKinds() as $k)
                        @php $state = $vehicle->paperState($k); $latest = $vehicle->latestPaper($k); @endphp
                        {{-- The licence and roadworthiness always show; a hackney permit for vehicles that carry fares; any other paper once the vehicle has one. --}}
                        @continue(! $latest && ! $k->is(K::VehicleLicence) && ! $k->is(K::Roadworthiness) && ! ($k->is(K::HackneyPermit) && in_array($vehicle->vehicle_type->value, ['commercial', 'bus', 'tricycle', 'motorcycle'], true)))
                        <div class="flex items-start justify-between gap-3"><dt class="text-gray-500">{{ $k->label() }}</dt>
                            <dd class="text-right"><span class="badge {{ Vehicle::stateClasses($state) }}">{{ Vehicle::stateLabel($state) }}</span>@if($latest?->expires_on)<div class="text-xs text-gray-500">{{ $latest->expires_on->format('j M Y') }}</div>@endif</dd></div>
                    @endforeach
                    <div class="flex justify-between gap-3 border-t border-gray-100 pt-2"><dt class="text-gray-500">Plate</dt><dd class="font-mono">{{ $vehicle->plate_number }}</dd></div>
                    @if($vehicle->plate)<div class="flex justify-between gap-3"><dt class="text-gray-500">From stock</dt><dd>{{ $vehicle->plate->issued_on?->format('j M Y') }}</dd></div>@endif
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Fees recorded</dt><dd class="tabular-nums">{{ $n($vehicle->papers->whereNull('cancelled_at')->sum('amount')) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Added by</dt><dd>{{ $vehicle->creator?->name ?? '—' }}</dd></div>
                </dl>
            </section>

            @if($canEdit)
                <form method="POST" action="{{ route('road-taxes.vehicles.status', $vehicle) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Status</p>
                    <label for="s_status" class="form-label">The vehicle is</label>
                    <select id="s_status" name="status" class="form-input">@foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($vehicle->status->value === $v)>{{ $l }}</option>@endforeach</select>
                    <label for="s_note" class="form-label">Why</label><input id="s_note" name="note" required maxlength="500" class="form-input">
                    <button class="btn-secondary btn-sm">Save</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
