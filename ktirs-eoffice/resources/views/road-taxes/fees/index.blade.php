<x-app-layout title="Fee schedule">
    <x-slot name="header">Road taxes fee schedule</x-slot>
    @include('road-taxes.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Paper or fine</th><th>Vehicle</th><th class="text-right">Amount (₦)</th><th class="text-right">Valid for</th>@if($isManager)<th></th>@endif</tr></thead>
                <tbody>
                @forelse($fees as $f)
                    <tr>
                        <td>{{ $f->itemLabel() }}</td>
                        <td>{{ $f->vehicle_type?->label() ?? 'Any' }}</td>
                        @if($isManager)
                            <td colspan="2">
                                <form id="fee_{{ $f->id }}" method="POST" action="{{ route('road-taxes.fees.update', $f) }}" class="flex flex-wrap justify-end gap-2">@csrf @method('PUT')
                                    <label for="amt_{{ $f->id }}" class="sr-only">Amount</label><input id="amt_{{ $f->id }}" name="amount" type="number" step="0.01" min="0" required value="{{ $f->amount }}" class="form-input mt-0 w-32 text-right">
                                    <label for="val_{{ $f->id }}" class="sr-only">Months valid</label><input id="val_{{ $f->id }}" name="validity_months" type="number" min="1" max="120" value="{{ $f->validity_months }}" placeholder="months" class="form-input mt-0 w-24 text-right">
                                    <button class="btn-secondary btn-sm">Save</button></form>
                            </td>
                            <td class="text-right"><form method="POST" action="{{ route('road-taxes.fees.destroy', $f) }}" onsubmit="return confirm('Remove this fee?')">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline">Remove</button></form></td>
                        @else
                            <td class="text-right tabular-nums">{{ number_format((float) $f->amount, 2) }}</td>
                            <td class="text-right">{{ $f->validity_months ? $f->validity_months.' months' : '—' }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-500">No fees set yet.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <p class="border-t border-gray-100 px-4 py-3 text-xs text-gray-500">A fee for a kind of vehicle comes before the fee for any vehicle. Papers that expire (vehicle licence, roadworthiness, hackney permit, licences and permits) run for the months shown, or 12 if blank. The amount can still be changed on each paper.</p>
        </section>

        @if($isManager)
            <aside class="min-w-0">
                <form method="POST" action="{{ route('road-taxes.fees.store') }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Add a fee</p>
                    <label for="n_item" class="form-label">Paper or fine</label><select id="n_item" name="item" class="form-input">@foreach($items as $v => $l)<option value="{{ $v }}" @selected(old('item') === $v)>{{ $l }}</option>@endforeach</select>
                    <label for="n_type" class="form-label">Vehicle</label><select id="n_type" name="vehicle_type" class="form-input"><option value="">Any</option>@foreach($types as $v => $l)<option value="{{ $v }}" @selected(old('vehicle_type') === $v)>{{ $l }}</option>@endforeach</select>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="n_amount" class="form-label">Amount (₦)</label><input id="n_amount" name="amount" type="number" step="0.01" min="0" required value="{{ old('amount') }}" class="form-input"></div>
                        <div><label for="n_valid" class="form-label">Months valid</label><input id="n_valid" name="validity_months" type="number" min="1" max="120" value="{{ old('validity_months') }}" class="form-input"></div>
                    </div>
                    <button class="btn-primary btn-sm">Add</button>
                </form>
            </aside>
        @endif
    </div>
</x-app-layout>
