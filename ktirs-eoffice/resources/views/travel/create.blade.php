<x-app-layout title="Ask to travel">
    <x-slot name="header">Ask to travel on duty</x-slot>
    @include('travel.partials.nav')

    @php
        $bands = $rates->map(fn ($r) => ['from' => $r->gl_from, 'to' => $r->gl_to, 'within_state' => (float) $r->within_state, 'outside_state' => (float) $r->outside_state, 'abroad' => (float) $r->abroad])->values();
        $days = $dayBands->map(fn ($b) => ['from' => $b->km_from, 'to' => $b->km_to, 'share' => $b->share])->values();
        $reasonShares = $reasons->mapWithKeys(fn ($r) => [$r->id => $r->day_share]);
        $first = $travellers->first();
    @endphp
    <form method="POST" action="{{ route('travel.store') }}" enctype="multipart/form-data" class="card mx-auto max-w-3xl"
          x-data="{
            bands: @js($bands), days: @js($days), reasonShares: @js($reasonShares), grades: @js($grades), routes: @js($routes),
            reason: '{{ old('travel_reason_id') }}', km: '{{ old('distance_km') }}',
            traveller: '{{ old('traveller_id', $first->id) }}', scope: '{{ old('scope', 'outside_state') }}',
            from: '{{ old('departs_on') }}', to: '{{ old('returns_on') }}', fare: '{{ old('fare') }}', other: '{{ old('other_costs') }}',
            get grade() { return this.grades[this.traveller] },
            get rate() { const b = this.bands.find(b => b.from <= this.grade && b.to >= this.grade); return b ? b[this.scope] : 0 },
            get nights() { if (! this.from || ! this.to) return 0; const n = Math.round((new Date(this.to) - new Date(this.from)) / 86400000); return n > 0 ? n : 0 },
            get bandShare() { const k = parseInt(this.km); if (! k) return 0; const d = this.days.find(d => d.from <= k && (d.to === null || d.to >= k)); return d ? d.share : 0 },
            get dayShare() { if (this.scope === 'abroad' || ! this.km) return 0; return this.bandShare * (this.reason ? this.reasonShares[this.reason] : 100) / 100 },
            get allowance() { return this.nights > 0 ? this.rate * this.nights : Math.round(this.rate * this.dayShare) / 100 },
            get estimate() { return this.allowance + (parseFloat(this.fare) || 0) + (parseFloat(this.other) || 0) },
            naira(n) { return '₦' + n.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
          }">@csrf
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            @if($travellers->count() > 1)
                <div class="sm:col-span-2"><label for="traveller_id" class="form-label">Who is travelling</label>
                    <select id="traveller_id" name="traveller_id" x-model="traveller" class="form-input">
                        @foreach($travellers as $p)<option value="{{ $p->id }}">{{ $p->id === auth()->id() ? 'Me ('.$p->name.')' : $p->name.' ('.($p->designation ?: $p->rank->label()).')' }}</option>@endforeach</select>
                    @error('traveller_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            @else
                <input type="hidden" name="traveller_id" value="{{ $first->id }}">
            @endif
            <div class="sm:col-span-2"><label for="purpose" class="form-label">Purpose of the trip</label>
                <textarea id="purpose" name="purpose" rows="3" required maxlength="2000" class="form-input" placeholder="e.g. Joint Tax Board quarterly meeting">{{ old('purpose', $doc?->subject) }}</textarea>
                @error('purpose')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="travel_reason_id" class="form-label">Reason for the trip</label>
                <select id="travel_reason_id" name="travel_reason_id" x-model="reason" required class="form-input">
                    <option value="">Choose…</option>
                    @foreach($reasons as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select>
                @error('travel_reason_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="destination" class="form-label">Destination</label>
                <input id="destination" name="destination" required maxlength="255" value="{{ old('destination') }}" placeholder="e.g. Abuja" class="form-input">
                @error('destination')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="distance_km" class="form-label">Kilometres covered, there and back</label>
                <input id="distance_km" name="distance_km" type="number" min="1" max="20000" x-model="km" :required="scope !== 'abroad'" class="form-input" :placeholder="scope === 'abroad' ? 'Not needed abroad' : 'e.g. 340'">
                @error('distance_km')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="scope" class="form-label">Where</label>
                <select id="scope" name="scope" x-model="scope" class="form-input">@foreach($scopes as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                @error('scope')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="mode" class="form-label">Means of travel</label>
                <select id="mode" name="mode" class="form-input">@foreach($modes as $v => $l)<option value="{{ $v }}" @selected(old('mode', 'road') === $v)>{{ $l }}</option>@endforeach</select>
                @error('mode')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="departs_on" class="form-label">Leaving on</label>
                <input id="departs_on" name="departs_on" type="date" required min="{{ today()->toDateString() }}" x-model="from" class="form-input">
                @error('departs_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="returns_on" class="form-label">Back on</label>
                <input id="returns_on" name="returns_on" type="date" required min="{{ today()->toDateString() }}" x-model="to" class="form-input">
                @error('returns_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="fare" class="form-label">Fare, return (₦)</label>
                <input id="fare" name="fare" type="number" min="0" step="0.01" x-model="fare" class="form-input" placeholder="0 for an official vehicle">
                @error('fare')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="other_costs" class="form-label">Other costs (₦)</label>
                <input id="other_costs" name="other_costs" type="number" min="0" step="0.01" x-model="other" class="form-input">
                @error('other_costs')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="other_note" class="form-label">What the other costs are for (optional)</label>
                <input id="other_note" name="other_note" maxlength="255" value="{{ old('other_note') }}" placeholder="e.g. conference registration, local transport" class="form-input"></div>

            <div class="rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-700 sm:col-span-2" aria-live="polite">
                <div x-show="nights > 0">Allowance at GL <span x-text="String(grade).padStart(2, '0')"></span>: <span x-text="nights"></span> night(s) × <span x-text="naira(rate)"></span> = <strong x-text="naira(allowance)"></strong></div>
                <div x-show="nights === 0">Day trip allowance at GL <span x-text="String(grade).padStart(2, '0')"></span>: <span x-text="+dayShare.toFixed(2)"></span>% of <span x-text="naira(rate)"></span> = <strong x-text="naira(allowance)"></strong></div>
                <div>Estimate: <strong x-text="naira(estimate)"></strong></div>
                <p class="mt-1 text-xs text-gray-500">From the <a href="{{ route('travel.rates.index') }}" class="underline">allowance rates</a>. A day trip (back the same day) gets a share of the night rate, by the kilometres covered and the reason for the trip.</p>
            </div>
            <div><label for="advance_requested" class="form-label">Advance needed (₦)</label>
                <input id="advance_requested" name="advance_requested" type="number" min="0" step="0.01" value="{{ old('advance_requested') }}" class="form-input" :placeholder="'Blank for the estimate, ' + naira(estimate)">
                @error('advance_requested')<p class="form-error">{{ $message }}</p>@enderror
                <p class="mt-1 text-xs text-gray-500">0 if you need no advance.</p></div>
            <div><label for="reference" class="form-label">Invitation in the e-Office (reference, optional)</label>
                <input id="reference" name="reference" maxlength="100" value="{{ old('reference', $doc?->reference) }}" class="form-input font-mono">
                @if($doc)<p class="mt-1 text-xs text-gray-500">{{ $doc->subject }}</p>@endif
                @error('reference')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="attachments" class="form-label">Invitation or other papers (optional)</label>
                <input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">
                @error('attachments')<p class="form-error">{{ $message }}</p>@enderror @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
            <p class="rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-700 sm:col-span-2" x-text="routes[traveller]"></p>
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Send the request</button>
            <a href="{{ route('travel.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
