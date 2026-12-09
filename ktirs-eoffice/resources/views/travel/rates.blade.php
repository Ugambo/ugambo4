<x-app-layout title="Travel rates and settings">
    <x-slot name="header">Travel rates and settings</x-slot>
    @include('travel.partials.nav')

    <p class="mb-4 text-sm text-gray-600">The travel settings, the allowance per night by grade level band, and the day trip rules. A request takes the rates in force when it is made.
        @if($canEdit) Set these to the current circular; rate changes apply to requests made from now on.@else Set by Administration &amp; General Services.@endif</p>

    <section class="card mb-6" aria-labelledby="travel-settings-h">
        <div class="card-header"><h2 id="travel-settings-h" class="font-semibold text-gray-900">Travel settings</h2></div>
        @if($canEdit)
            <form method="POST" action="{{ route('travel.settings.update') }}" class="grid grid-cols-1 items-end gap-4 px-4 py-3 sm:grid-cols-[1fr_1fr_auto]">@csrf @method('PUT')
                <div><label for="travel_retire_days" class="form-label">Working days to report and retire after a trip</label>
                    <input id="travel_retire_days" name="travel_retire_days" type="number" min="1" max="60" required value="{{ old('travel_retire_days', $retireDays) }}" class="form-input">
                    @error('travel_retire_days')<p class="form-error">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-gray-500">Counted from the day the traveller returns. After it, the traveller is reminded and Accounts sees it as overdue.</p></div>
                <div><label for="travel_ec_threshold" class="form-label">Estimated cost that needs the EC (₦)</label>
                    <input id="travel_ec_threshold" name="travel_ec_threshold" type="number" min="0" step="1" required value="{{ old('travel_ec_threshold', (int) $threshold) }}" class="form-input">
                    @error('travel_ec_threshold')<p class="form-error">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-gray-500">A trip estimated at this or more goes to the EC, as does all travel abroad and travel by the EDs.</p></div>
                <button class="btn-primary">Save</button>
            </form>
        @else
            <dl class="grid grid-cols-1 gap-3 px-4 py-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">Report and retire within</dt><dd>{{ $retireDays }} working days of return</dd></div>
                <div><dt class="text-gray-500">The EC approves trips estimated at</dt><dd>{{ \App\Models\TravelRequest::naira($threshold) }} or more, all travel abroad and the EDs' travel</dd></div>
            </dl>
        @endif
    </section>

    <h2 class="mb-2 text-base font-semibold text-gray-900">Rates per night</h2>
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

    <h2 class="mb-2 mt-8 text-base font-semibold text-gray-900">Day trips</h2>
    <p class="mb-4 text-sm text-gray-600">A trip out and back the same day has no nights. It gets a share of the night rate for the officer's grade level,
        by the kilometres covered there and back, times the share the reason for the trip carries. For example, 50% for 150–299 km on a reason that carries 100%
        gives half the night rate.</p>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card">
            <div class="card-header"><h3 class="font-semibold text-gray-900">By kilometres covered</h3></div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Kilometres, there and back</th><th class="text-right">Share of the night rate</th>@if($canEdit)<th></th>@endif</tr></thead>
                <tbody>
                @forelse($dayBands as $b)
                    @if($canEdit)
                        <tr><td colspan="3" class="p-0">
                            <form method="POST" action="{{ route('travel.day-bands.update', $b) }}" class="grid grid-cols-[1fr_1fr_1fr_auto] items-end gap-2 px-4 py-2">@csrf @method('PUT')
                                <input name="km_from" type="number" min="0" value="{{ $b->km_from }}" required aria-label="From km" class="form-input">
                                <input name="km_to" type="number" min="0" value="{{ $b->km_to }}" aria-label="To km (blank: and over)" placeholder="and over" class="form-input">
                                <span class="flex items-center gap-1"><input name="share" type="number" min="0" max="100" value="{{ $b->share }}" required aria-label="Share (%)" class="form-input text-right">%</span>
                                <span class="flex gap-1"><button class="btn-secondary btn-sm">Save</button>
                                    <button form="del-band-{{ $b->id }}" class="btn-secondary btn-sm text-red-700" aria-label="Remove {{ $b->rangeLabel() }}">Remove</button></span>
                            </form>
                            <form id="del-band-{{ $b->id }}" method="POST" action="{{ route('travel.day-bands.destroy', $b) }}" onsubmit="return confirm('Remove this band?')">@csrf @method('DELETE')</form>
                        </td></tr>
                    @else
                        <tr><td>{{ $b->rangeLabel() }}</td><td class="text-right tabular-nums">{{ $b->share }}%</td></tr>
                    @endif
                @empty
                    <tr><td colspan="3" class="py-6 text-center text-gray-500">No bands yet. Without them, day trips carry no allowance.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @error('km_from')<p class="form-error px-4 pb-2">{{ $message }}</p>@enderror
            @error('km_to')<p class="form-error px-4 pb-2">{{ $message }}</p>@enderror
            @error('share')<p class="form-error px-4 pb-2">{{ $message }}</p>@enderror
            @if($canEdit)
                <form method="POST" action="{{ route('travel.day-bands.store') }}" class="grid grid-cols-[1fr_1fr_1fr_auto] items-end gap-2 border-t border-gray-100 px-4 py-3">@csrf
                    <div><label for="km_from" class="form-label">From km</label><input id="km_from" name="km_from" type="number" min="0" required class="form-input"></div>
                    <div><label for="km_to" class="form-label">To km</label><input id="km_to" name="km_to" type="number" min="0" placeholder="and over" class="form-input"></div>
                    <div><label for="share" class="form-label">Share (%)</label><input id="share" name="share" type="number" min="0" max="100" required class="form-input"></div>
                    <button class="btn-primary">Add</button>
                </form>
            @endif
        </section>

        <section class="card">
            <div class="card-header"><h3 class="font-semibold text-gray-900">Reasons for the trip</h3></div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Reason</th><th class="text-right">Day trip share</th>@if($canEdit)<th>In use</th><th></th>@endif</tr></thead>
                <tbody>
                @forelse($reasons as $r)
                    @if($canEdit)
                        <tr><td colspan="4" class="p-0">
                            <form method="POST" action="{{ route('travel.reasons.update', $r) }}" class="grid grid-cols-[1fr_6rem_auto_auto] items-center gap-2 px-4 py-2">@csrf @method('PUT')
                                <input name="name" value="{{ $r->name }}" required maxlength="80" aria-label="Reason" class="form-input">
                                <span class="flex items-center gap-1"><input name="day_share" type="number" min="0" max="100" value="{{ $r->day_share }}" required aria-label="Day trip share (%)" class="form-input text-right">%</span>
                                <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="active" value="1" @checked($r->active) class="rounded border-gray-300"> In use</label>
                                <button class="btn-secondary btn-sm">Save</button>
                            </form>
                        </td></tr>
                    @else
                        <tr @class(['text-gray-400' => ! $r->active])><td>{{ $r->name }}@unless($r->active) (no longer used)@endunless</td><td class="text-right tabular-nums">{{ $r->day_share }}%</td></tr>
                    @endif
                @empty
                    <tr><td colspan="4" class="py-6 text-center text-gray-500">No reasons yet.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @error('name')<p class="form-error px-4 pb-2">{{ $message }}</p>@enderror
            @error('day_share')<p class="form-error px-4 pb-2">{{ $message }}</p>@enderror
            @if($canEdit)
                <form method="POST" action="{{ route('travel.reasons.store') }}" class="grid grid-cols-[1fr_6rem_auto] items-end gap-2 border-t border-gray-100 px-4 py-3">@csrf
                    <div><label for="name" class="form-label">New reason</label><input id="name" name="name" required maxlength="80" class="form-input"></div>
                    <div><label for="day_share" class="form-label">Share (%)</label><input id="day_share" name="day_share" type="number" min="0" max="100" value="100" required class="form-input"></div>
                    <button class="btn-primary">Add</button>
                </form>
                <p class="px-4 pb-3 text-xs text-gray-500">A reason no longer in use stays on past requests but is not offered on new ones. 0% means a day trip for that reason carries no allowance.</p>
            @endif
        </section>
    </div>
</x-app-layout>
