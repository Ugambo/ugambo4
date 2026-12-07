@php use App\Enums\CommissionStatus as CS; $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Agents">
    <x-slot name="header">Collection agents and commission</x-slot>
    @if(auth()->user()->canSeeRoadTaxes())@include('road-taxes.partials.nav')@endif

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
        <div><label for="month" class="form-label">Month</label><input id="month" name="month" type="month" value="{{ $month }}" max="{{ today()->format('Y-m') }}" class="form-input"></div>
        <button class="btn-secondary">Show</button>
    </form>

    @if($toPay->isNotEmpty())
        <section class="card mb-6">
            <div class="card-header"><h2 class="font-semibold">Approved, waiting to be paid</h2></div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Agent</th><th>Month</th><th class="text-right">Commission</th>@if($canPay)<th>Record payment</th>@endif</tr></thead>
                <tbody>
                @foreach($toPay as $s)
                    <tr>
                        <td><a href="{{ route('road-taxes.agents.show', $s->road_agent_id) }}" class="text-brand-700 hover:underline">{{ $s->agent->label() }}</a>@if($s->agent->phone)<div class="text-xs text-gray-500">{{ $s->agent->phone }}</div>@endif</td>
                        <td>{{ $s->monthLabel() }}</td>
                        <td class="text-right tabular-nums">{{ $n($s->amount) }}</td>
                        @if($canPay)<td>
                            <form method="POST" action="{{ route('road-taxes.commission.paid', $s) }}" class="flex flex-wrap items-end gap-2">@csrf
                                <div><label for="pd_{{ $s->id }}" class="sr-only">Paid on</label><input id="pd_{{ $s->id }}" name="paid_on" type="date" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input mt-0"></div>
                                <div><label for="pr_{{ $s->id }}" class="sr-only">Payment reference</label><input id="pr_{{ $s->id }}" name="payment_reference" required maxlength="100" placeholder="PV or transfer ref." class="form-input mt-0"></div>
                                <button class="btn-primary btn-sm">Paid</button></form></td>@endif
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </section>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <div class="card-header"><h2 class="font-semibold">{{ $monthLabel }}</h2>
                @if($isManager)
                    <form method="POST" action="{{ route('road-taxes.commission.generate') }}">@csrf<input type="hidden" name="month" value="{{ $month }}"><button class="btn-secondary btn-sm">Work out commission</button></form>
                @endif
            </div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Agent</th><th>Office</th><th class="text-right">Papers</th><th class="text-right">Collected</th><th class="text-right">Rate</th><th>Commission</th></tr></thead>
                <tbody>
                @forelse($agents as $a)
                    @php $c = $collected[$a->id] ?? null; $s = $statements[$a->id] ?? null; @endphp
                    <tr @class(['text-gray-400' => ! $a->is_active])>
                        <td><a href="{{ route('road-taxes.agents.show', $a) }}" class="text-brand-700 hover:underline">{{ $a->label() }}</a>@if(! $a->is_active)<div class="text-xs">Inactive</div>@endif</td>
                        <td>{{ $a->office?->name }}</td>
                        <td class="text-right tabular-nums">{{ $c->papers ?? 0 }}</td>
                        <td class="text-right tabular-nums">{{ $n($c->total ?? 0) }}</td>
                        <td class="text-right tabular-nums">{{ number_format((float) $a->commission_rate, 2) }}%</td>
                        <td class="whitespace-nowrap">
                            @if($s)
                                <span class="tabular-nums">{{ $n($s->amount) }}</span> <span class="badge {{ $s->status->badgeClasses() }}">{{ $s->status->label() }}</span>
                                @if($s->status === CS::Draft && $isManager)
                                    <form method="POST" action="{{ route('road-taxes.commission.approve', $s) }}" class="mt-1">@csrf<button class="text-xs text-brand-700 hover:underline">Approve for payment</button></form>
                                @endif
                            @else <span class="text-gray-500">—</span> @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-gray-500">No agents.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <p class="border-t border-gray-100 px-4 py-3 text-xs text-gray-500">Commission is worked out on the fees of papers recorded against the agent in the month (cancelled papers left out). Approved statements go to Finance & Accounts to pay; a draft is worked out again if more papers come in.</p>
        </section>

        <aside class="min-w-0 space-y-4">
            @if($isManager)
                <form method="POST" action="{{ route('road-taxes.agents.store') }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Add an agent</p>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="a_code" class="form-label">Code</label><input id="a_code" name="code" required maxlength="20" value="{{ old('code') }}" class="form-input font-mono uppercase"></div>
                        <div><label for="a_rate" class="form-label">Commission (%)</label><input id="a_rate" name="commission_rate" type="number" step="0.01" min="0" max="50" required value="{{ old('commission_rate', '5') }}" class="form-input"></div>
                    </div>
                    <label for="a_name" class="form-label">Name</label><input id="a_name" name="name" required maxlength="200" value="{{ old('name') }}" class="form-input">
                    <label for="a_phone" class="form-label">Phone</label><input id="a_phone" name="phone" maxlength="30" value="{{ old('phone') }}" class="form-input">
                    <label for="a_office" class="form-label">Office</label><select id="a_office" name="revenue_centre_id" required class="form-input">@foreach($offices as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
                    <button class="btn-primary btn-sm">Add</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
