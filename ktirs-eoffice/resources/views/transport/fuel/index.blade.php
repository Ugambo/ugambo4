<x-app-layout title="Fuel">
    <x-slot name="header">Fuel log</x-slot>
    @include('transport.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <form method="GET" class="card grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-4">
                <div class="col-span-2"><label for="vehicle" class="form-label">Vehicle</label>
                    <select id="vehicle" name="vehicle" class="form-input"><option value="">All</option>
                        @foreach($vehicles as $v)<option value="{{ $v->id }}" @selected((int) $filters['vehicle'] === $v->id)>{{ $v->plate_number }} — {{ trim($v->make.' '.$v->model) }}</option>@endforeach</select></div>
                <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="form-input"></div>
                <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="form-input"></div>
                <div class="col-span-2"><button class="btn-secondary">Show</button></div>
            </form>

            <section class="card">
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Date</th><th>Vehicle</th><th class="text-right">Litres</th><th class="text-right">Amount (₦)</th><th class="text-right">Odometer</th><th>Station · receipt</th>@if($manager)<th></th>@endif</tr></thead>
                    <tbody>
                    @forelse($fills as $f)
                        <tr>
                            <td class="whitespace-nowrap">{{ $f->filled_on->format('j M Y') }}</td>
                            <td><a href="{{ route('transport.fleet.show', $f->vehicle) }}" class="text-brand-700 hover:underline">{{ $f->vehicle->plate_number }}</a>@if($f->driver)<div class="text-xs text-gray-500">{{ $f->driver->name }}</div>@endif</td>
                            <td class="text-right tabular-nums">{{ number_format((float) $f->litres, 1) }}</td>
                            <td class="text-right tabular-nums">{{ number_format((float) $f->amount, 2) }}</td>
                            <td class="text-right tabular-nums">{{ $f->odometer ? number_format($f->odometer) : '—' }}</td>
                            <td class="text-sm">{{ $f->station ?? '—' }}@if($f->receipt_no)<div class="text-xs text-gray-500">{{ $f->receipt_no }}</div>@endif</td>
                            @if($manager)
                                <td><details class="text-xs"><summary class="cursor-pointer text-gray-500">Delete</summary>
                                    <form method="POST" action="{{ route('transport.fuel.destroy', $f) }}" class="mt-1 flex gap-1">@csrf @method('DELETE')
                                        <input name="reason" required maxlength="1000" placeholder="Why" aria-label="Reason" class="form-input py-1 text-xs"><button class="btn-secondary btn-sm">Delete</button></form></details></td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-6 text-center text-gray-500">No fuel recorded in this period.</td></tr>
                    @endforelse
                    </tbody>
                    @if($sum->n)
                        <tfoot><tr class="border-t-2 border-gray-300 font-semibold"><td colspan="2">{{ $sum->n }} fill(s)</td><td class="text-right tabular-nums">{{ number_format((float) $sum->litres, 1) }}</td><td class="text-right tabular-nums">{{ number_format((float) $sum->amount, 2) }}</td><td colspan="{{ $manager ? 3 : 2 }}"></td></tr></tfoot>
                    @endif
                </table></div>
                <div class="px-4 py-3">{{ $fills->links() }}</div>
            </section>
        </div>

        @if($officer)
            <form method="POST" action="{{ route('transport.fuel.store') }}" class="card card-body order-first min-w-0 space-y-2 text-sm lg:order-none">@csrf
                <p class="font-semibold">Record fuel</p>
                <select name="fleet_vehicle_id" required aria-label="Vehicle" class="form-input"><option value="">Vehicle…</option>
                    @foreach($vehicles as $v)<option value="{{ $v->id }}" @selected((int) old('fleet_vehicle_id', $filters['vehicle']) === $v->id)>{{ $v->plate_number }} — {{ trim($v->make.' '.$v->model) }} ({{ number_format($v->odometer) }} km)</option>@endforeach</select>
                @error('fleet_vehicle_id')<p class="form-error">{{ $message }}</p>@enderror
                <label for="filled_on" class="form-label">Date</label>
                <input id="filled_on" name="filled_on" type="date" required max="{{ today()->toDateString() }}" value="{{ old('filled_on', today()->toDateString()) }}" class="form-input">
                @error('filled_on')<p class="form-error">{{ $message }}</p>@enderror
                <div class="grid grid-cols-2 gap-2">
                    <div><label for="litres" class="form-label">Litres</label><input id="litres" name="litres" type="number" step="0.01" min="0.5" required value="{{ old('litres') }}" class="form-input"></div>
                    <div><label for="amount" class="form-label">Amount (₦)</label><input id="amount" name="amount" type="number" step="0.01" min="1" required value="{{ old('amount') }}" class="form-input"></div>
                </div>
                @error('litres')<p class="form-error">{{ $message }}</p>@enderror
                @error('amount')<p class="form-error">{{ $message }}</p>@enderror
                <label for="odometer" class="form-label">Odometer (km)</label>
                <input id="odometer" name="odometer" type="number" min="0" value="{{ old('odometer') }}" class="form-input">
                @error('odometer')<p class="form-error">{{ $message }}</p>@enderror
                <input name="station" maxlength="255" value="{{ old('station') }}" placeholder="Filling station" aria-label="Filling station" class="form-input">
                <input name="receipt_no" maxlength="60" value="{{ old('receipt_no') }}" placeholder="Receipt or coupon number" aria-label="Receipt number" class="form-input">
                <select name="driver_id" aria-label="Driver" class="form-input"><option value="">Driver (optional)</option>
                    @foreach($drivers as $d)<option value="{{ $d->user_id }}" @selected((int) old('driver_id') === $d->user_id)>{{ $d->user->name }}</option>@endforeach</select>
                <button class="btn-primary btn-sm">Record</button>
            </form>
        @endif
    </div>
</x-app-layout>
