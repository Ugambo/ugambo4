@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Papers issued">
    <x-slot name="header">Papers issued and fees</x-slot>
    @include('road-taxes.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-8">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, plate, holder or receipt" class="form-input"></div>
        <div><label for="kind" class="form-label">Paper</label>
            <select id="kind" name="kind" class="form-input"><option value="">All</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="office" class="form-label">Office</label>
            <select id="office" name="office" class="form-input"><option value="">All</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) ($filters['office'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div><label for="agent" class="form-label">Agent</label>
            <select id="agent" name="agent" class="form-input"><option value="">Any</option>@foreach($agents as $a)<option value="{{ $a->id }}" @selected((int) ($filters['agent'] ?? 0) === $a->id)>{{ $a->code }}</option>@endforeach</select></div>
        <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="form-input"></div>
        <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="form-input"></div>
        <div class="flex items-end"><label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="cancelled" value="1" @checked($filters['cancelled'] ?? false) class="rounded border-gray-300"> Cancelled only</label></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-8">
            <button class="btn-secondary">Show</button>
            @if($canRecord)
                <a href="{{ route('road-taxes.papers.person') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Driver's licence or learner's permit</a>
                <a href="{{ route('road-taxes.papers.import') }}" class="btn-secondary whitespace-nowrap"><x-icon name="upload" class="h-4 w-4" /> Import from the platform</a>
            @endif
            <span class="ml-auto self-center text-sm text-gray-700">Fees in the period: <strong class="tabular-nums">{{ $n($total) }}</strong></span>
        </div>
    </form>
    <p class="mb-3 text-sm text-gray-600">Renewals and other papers for a vehicle are recorded on the vehicle's page.</p>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Paper</th><th>For</th><th>Issued</th><th>Expires</th><th class="text-right">Fee</th><th>Office · receipt</th><th></th></tr></thead>
            <tbody>
            @forelse($papers as $p)
                <tr @class(['text-gray-400' => $p->cancelled_at])>
                    <td>{{ $p->kind->label() }}<div class="font-mono text-xs text-gray-500">{{ $p->number }}</div>@if($p->cancelled_at)<div class="text-xs text-red-700">Cancelled: {{ $p->cancel_reason }}</div>@endif</td>
                    <td>@if($p->vehicle)<a href="{{ route('road-taxes.vehicles.show', $p->vehicle) }}" class="font-mono text-brand-700 hover:underline">{{ $p->vehicle->plate_number }}</a><div class="text-xs text-gray-500">{{ $p->holder_name }}</div>@else{{ $p->holder_name }}@if($p->holder_phone)<div class="text-xs text-gray-500">{{ $p->holder_phone }}</div>@endif @endif</td>
                    <td class="whitespace-nowrap">{{ $p->issued_on->format('j M Y') }}</td>
                    <td class="whitespace-nowrap">{{ $p->expires_on?->format('j M Y') ?? '—' }}</td>
                    <td class="text-right tabular-nums">{{ $n($p->amount) }}</td>
                    <td>{{ $p->office?->name }}<div class="text-xs text-gray-500">{{ $p->receipt_reference ?? '—' }}@if($p->agent) · {{ $p->agent->code }}@endif @if($p->source === 'import') · imported @endif</div></td>
                    <td class="text-right">
                        @if(! $p->cancelled_at && ! $p->vehicle_id && ($isManager || (\App\Support\RoadTaxAccess::canWorkAt(auth()->user(), $p->revenue_centre_id) && $p->created_at->isToday())))
                            <details class="text-left"><summary class="cursor-pointer text-xs text-red-700">Cancel</summary>
                                <form method="POST" action="{{ route('road-taxes.papers.cancel', $p) }}" class="mt-2 w-56 space-y-2">@csrf
                                    <label for="reason_{{ $p->id }}" class="sr-only">Reason</label><input id="reason_{{ $p->id }}" name="reason" required maxlength="250" placeholder="Why?" class="form-input">
                                    <button class="btn-secondary btn-sm">Cancel the paper</button></form></details>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No papers match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $papers->links() }}</div>
    </section>
</x-app-layout>
