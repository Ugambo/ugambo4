@php use App\Enums\CommissionStatus as CS; $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout :title="$agent->label()">
    <x-slot name="header">{{ $agent->name }}</x-slot>
    @if(auth()->user()->canSeeRoadTaxes())@include('road-taxes.partials.nav')@endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Commission statements</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Month</th><th class="text-right">Collections</th><th class="text-right">Rate</th><th class="text-right">Commission</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($statements as $s)
                        <tr>
                            <td>{{ $s->monthLabel() }}</td>
                            <td class="text-right tabular-nums">{{ $n($s->collections) }}</td>
                            <td class="text-right tabular-nums">{{ number_format((float) $s->rate, 2) }}%</td>
                            <td class="text-right tabular-nums">{{ $n($s->amount) }}</td>
                            <td><span class="badge {{ $s->status->badgeClasses() }}">{{ $s->status->label() }}</span>
                                @if($s->approver)<div class="text-xs text-gray-500">Approved by {{ $s->approver->name }}</div>@endif
                                @if($s->status === CS::Paid)<div class="text-xs text-gray-500">Paid {{ $s->paid_on?->format('j M Y') }} · {{ $s->payment_reference }}</div>@endif
                                @if($s->status === CS::Draft && $isManager)<form method="POST" action="{{ route('road-taxes.commission.approve', $s) }}" class="mt-1">@csrf<button class="text-xs text-brand-700 hover:underline">Approve for payment</button></form>@endif
                                @if($s->status === CS::Approved && $canPay)
                                    <form method="POST" action="{{ route('road-taxes.commission.paid', $s) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf
                                        <label for="pd_{{ $s->id }}" class="sr-only">Paid on</label><input id="pd_{{ $s->id }}" name="paid_on" type="date" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input mt-0 w-auto">
                                        <label for="pr_{{ $s->id }}" class="sr-only">Payment reference</label><input id="pr_{{ $s->id }}" name="payment_reference" required maxlength="100" placeholder="PV or transfer ref." class="form-input mt-0 w-auto">
                                        <button class="btn-primary btn-sm">Paid</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-500">No statements yet.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            @if(auth()->user()->canSeeRoadTaxes())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Latest papers</h2><a href="{{ route('road-taxes.papers.index', ['agent' => $agent->id, 'from' => today()->subYear()->toDateString()]) }}" class="text-sm text-brand-700 hover:underline">All</a></div>
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th>Paper</th><th>For</th><th>Issued</th><th class="text-right">Fee</th></tr></thead>
                        <tbody>
                        @forelse($papers as $p)
                            <tr><td>{{ $p->kind->label() }}<div class="font-mono text-xs text-gray-500">{{ $p->number }}</div></td><td>{{ $p->vehicle?->plate_number ?? $p->holder_name }}</td>
                                <td class="whitespace-nowrap">{{ $p->issued_on->format('j M Y') }}</td><td class="text-right tabular-nums">{{ $n($p->amount) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="py-6 text-center text-gray-500">None recorded.</td></tr>
                        @endforelse
                        </tbody>
                    </table></div>
                </section>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Code</dt><dd class="font-mono">{{ $agent->code }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Office</dt><dd class="text-right">{{ $agent->office?->name }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Phone</dt><dd>{{ $agent->phone ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Commission</dt><dd>{{ number_format((float) $agent->commission_rate, 2) }}%</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Status</dt><dd>{{ $agent->is_active ? 'Active' : 'Inactive' }}</dd></div>
                </dl>
            </section>
            @if($isManager)
                <form method="POST" action="{{ route('road-taxes.agents.update', $agent) }}" class="card card-body space-y-2 text-sm">@csrf @method('PUT')
                    <p class="font-semibold">Edit</p>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="e_code" class="form-label">Code</label><input id="e_code" name="code" required maxlength="20" value="{{ old('code', $agent->code) }}" class="form-input font-mono uppercase"></div>
                        <div><label for="e_rate" class="form-label">Commission (%)</label><input id="e_rate" name="commission_rate" type="number" step="0.01" min="0" max="50" required value="{{ old('commission_rate', $agent->commission_rate) }}" class="form-input"></div>
                    </div>
                    <label for="e_name" class="form-label">Name</label><input id="e_name" name="name" required maxlength="200" value="{{ old('name', $agent->name) }}" class="form-input">
                    <label for="e_phone" class="form-label">Phone</label><input id="e_phone" name="phone" maxlength="30" value="{{ old('phone', $agent->phone) }}" class="form-input">
                    <label for="e_office" class="form-label">Office</label><select id="e_office" name="revenue_centre_id" required class="form-input">@foreach($offices as $o)<option value="{{ $o->id }}" @selected($agent->revenue_centre_id === $o->id)>{{ $o->name }}</option>@endforeach</select>
                    <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($agent->is_active) class="rounded border-gray-300"> Active</label>
                    <p class="text-xs text-gray-500">A new rate applies to statements worked out from now; approved ones keep theirs.</p>
                    <button class="btn-secondary btn-sm">Save</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
