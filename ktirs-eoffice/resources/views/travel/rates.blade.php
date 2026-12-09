<x-app-layout title="Allowance rates">
    <x-slot name="header">Travel allowance rates</x-slot>
    @include('travel.partials.nav')

    <p class="mb-4 text-sm text-gray-600">Allowance per night by grade level band. A request takes the rate in force when it is made.
        @if($canEdit) Set these to the rates in the current circular; changes apply to requests made from now on.@endif</p>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Band</th><th>Grade levels</th><th class="text-right">Within Katsina State</th><th class="text-right">Elsewhere in Nigeria</th><th class="text-right">Abroad</th>@if($canEdit)<th></th>@endif</tr></thead>
            <tbody>
            @forelse($rates as $r)
                @if($canEdit)
                    <tr>
                        <td colspan="6" class="p-0">
                            <form method="POST" action="{{ route('travel.rates.update', $r) }}" class="grid grid-cols-2 items-end gap-2 px-4 py-2 sm:grid-cols-[1fr_4rem_4rem_1fr_1fr_1fr_auto]">@csrf @method('PUT')
                                <input name="label" value="{{ $r->label }}" required maxlength="60" aria-label="Band" class="form-input col-span-2 sm:col-span-1">
                                <input name="gl_from" type="number" min="1" max="17" value="{{ $r->gl_from }}" required aria-label="From grade level" class="form-input">
                                <input name="gl_to" type="number" min="1" max="17" value="{{ $r->gl_to }}" required aria-label="To grade level" class="form-input">
                                <input name="within_state" type="number" min="0" step="0.01" value="{{ (float) $r->within_state }}" required aria-label="Within Katsina State" class="form-input text-right">
                                <input name="outside_state" type="number" min="0" step="0.01" value="{{ (float) $r->outside_state }}" required aria-label="Elsewhere in Nigeria" class="form-input text-right">
                                <input name="abroad" type="number" min="0" step="0.01" value="{{ (float) $r->abroad }}" required aria-label="Abroad" class="form-input text-right">
                                <span class="flex gap-1"><button class="btn-secondary btn-sm">Save</button>
                                    <button form="del-{{ $r->id }}" class="btn-secondary btn-sm text-red-700" aria-label="Remove {{ $r->label }}">Remove</button></span>
                            </form>
                            <form id="del-{{ $r->id }}" method="POST" action="{{ route('travel.rates.destroy', $r) }}" onsubmit="return confirm('Remove this band?')">@csrf @method('DELETE')</form>
                        </td>
                    </tr>
                @else
                    <tr><td>{{ $r->label }}</td><td>GL {{ str_pad((string) $r->gl_from, 2, '0', STR_PAD_LEFT) }}–{{ str_pad((string) $r->gl_to, 2, '0', STR_PAD_LEFT) }}</td>
                        <td class="text-right tabular-nums">{{ \App\Models\TravelRequest::naira($r->within_state) }}</td>
                        <td class="text-right tabular-nums">{{ \App\Models\TravelRequest::naira($r->outside_state) }}</td>
                        <td class="text-right tabular-nums">{{ \App\Models\TravelRequest::naira($r->abroad) }}</td></tr>
                @endif
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No rates yet. Without them, requests carry no allowance.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @error('gl_from')<p class="form-error px-4 pb-2">{{ $message }}</p>@enderror
        @error('gl_to')<p class="form-error px-4 pb-2">{{ $message }}</p>@enderror
    </section>

    @if($canEdit)
        <form method="POST" action="{{ route('travel.rates.store') }}" class="card mt-4 grid grid-cols-2 items-end gap-3 p-4 sm:grid-cols-[1fr_4rem_4rem_1fr_1fr_1fr_auto]">@csrf
            <div class="col-span-2 sm:col-span-1"><label for="label" class="form-label">New band</label><input id="label" name="label" required maxlength="60" class="form-input"></div>
            <div><label for="gl_from" class="form-label">GL from</label><input id="gl_from" name="gl_from" type="number" min="1" max="17" required class="form-input"></div>
            <div><label for="gl_to" class="form-label">GL to</label><input id="gl_to" name="gl_to" type="number" min="1" max="17" required class="form-input"></div>
            <div><label for="within_state" class="form-label">Within the State</label><input id="within_state" name="within_state" type="number" min="0" step="0.01" required class="form-input"></div>
            <div><label for="outside_state" class="form-label">Elsewhere</label><input id="outside_state" name="outside_state" type="number" min="0" step="0.01" required class="form-input"></div>
            <div><label for="abroad" class="form-label">Abroad</label><input id="abroad" name="abroad" type="number" min="0" step="0.01" required class="form-input"></div>
            <button class="btn-primary">Add</button>
        </form>
    @endif
</x-app-layout>
