@php use App\Enums\OffenceStatus as OS; $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout :title="$ticket->number">
    <x-slot name="header">{{ $ticket->offence->label() }}</x-slot>
    @include('road-taxes.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $ticket->number }}</span>
        <span class="badge {{ $ticket->status->badgeClasses() }}">{{ $ticket->status->label() }}</span>
        @if($ticket->isHeld())<span class="badge bg-red-100 text-red-800">Vehicle held</span>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">When · where</dt><dd>{{ $ticket->offence_on->format('j M Y') }} · {{ $ticket->location }}</dd></div>
                    <div><dt class="text-gray-500">Office · officer</dt><dd>{{ $ticket->office?->name }} · {{ $ticket->officer?->name ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Vehicle</dt><dd>@if($ticket->vehicle)<a href="{{ route('road-taxes.vehicles.show', $ticket->vehicle) }}" class="font-mono text-brand-700 hover:underline">{{ $ticket->plate_number }}</a> · {{ $ticket->vehicle->description() }}@else<span class="font-mono">{{ $ticket->plate_number ?? 'No plate' }}</span>@if($ticket->plate_number) (not on the register)@endif @endif</dd></div>
                    <div><dt class="text-gray-500">Driver or owner</dt><dd>{{ $ticket->offender_name }}@if($ticket->offender_phone) · {{ $ticket->offender_phone }}@endif</dd></div>
                    @if($ticket->note)<div class="sm:col-span-2"><dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $ticket->note }}</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">History</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($history as $h)
                        <li class="flex gap-3 px-4 py-2.5"><span class="w-32 shrink-0 text-gray-500">{{ $h->created_at->format('j M Y, H:i') }}</span><div class="min-w-0">{{ $h->description }}<div class="text-xs text-gray-500">{{ $h->causer?->name }}</div></div></li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Fine</dt><dd class="font-semibold tabular-nums">{{ $n($ticket->fine) }}</dd></div>
                    @if($ticket->paid_on)<div class="flex justify-between gap-3"><dt class="text-gray-500">Paid</dt><dd>{{ $ticket->paid_on->format('j M Y') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Receipt</dt><dd class="break-all text-right">{{ $ticket->receipt_reference }}</dd></div>@endif
                    @if($ticket->impounded)<div class="flex justify-between gap-3 border-t border-gray-100 pt-1"><dt class="text-gray-500">Vehicle held</dt><dd>{{ $ticket->released_on ? 'Released '.$ticket->released_on->format('j M Y') : 'Still held' }}</dd></div>@endif
                </dl>
            </section>

            @if($ticket->status === OS::Unpaid && $canWork)
                <form method="POST" action="{{ route('road-taxes.offences.pay', $ticket) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Fine paid</p>
                    <label for="pay_on" class="form-label">Paid on</label><input id="pay_on" name="paid_on" type="date" required value="{{ today()->toDateString() }}" min="{{ $ticket->offence_on->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input">
                    <label for="pay_ref" class="form-label">Receipt or payment reference</label><input id="pay_ref" name="receipt_reference" required maxlength="100" class="form-input">
                    <button class="btn-primary btn-sm">Record payment</button>
                </form>
            @endif
            @if($ticket->status === OS::Unpaid && ($canWaive || $canCourt))
                <form method="POST" action="{{ route('road-taxes.offences.resolve', $ticket) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Waive or charge to court</p>
                    <label for="res_status" class="form-label">Result</label>
                    <select id="res_status" name="status" class="form-input">@if($canWaive)<option value="waived">Waive the fine</option>@endif @if($canCourt)<option value="court">Charge to the mobile court</option>@endif</select>
                    <label for="res_note" class="form-label">Reason</label><textarea id="res_note" name="note" rows="2" required maxlength="500" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Save</button>
                </form>
            @endif
            @if($ticket->isHeld() && $canWork)
                <form method="POST" action="{{ route('road-taxes.offences.release', $ticket) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Release the vehicle</p>
                    @if($ticket->status === OS::Unpaid)<p class="text-gray-600">Record the fine paid (or waived) first.</p>@endif
                    <label for="rel_on" class="form-label">Released on</label><input id="rel_on" name="released_on" type="date" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input">
                    <button class="btn-secondary btn-sm" @disabled($ticket->status === OS::Unpaid)>Release</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
