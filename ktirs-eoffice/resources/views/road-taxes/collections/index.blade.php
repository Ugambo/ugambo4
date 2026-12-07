@php $n = fn ($a) => ((float) $a < -0.004 ? '−' : '').'₦'.number_format(abs((float) $a), 2); @endphp
<x-app-layout title="Collections and banking">
    <x-slot name="header">Daily collections and banking</x-slot>
    @include('road-taxes.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div><label for="office" class="form-label">Office</label>
            <select id="office" name="office" class="form-input"><option value="">All</option>@foreach($officeChoices as $o)<option value="{{ $o->id }}" @selected((int) ($filters['office'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="form-input"></div>
        <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="form-input"></div>
        <div class="flex items-end"><label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="unexplained" value="1" @checked($filters['unexplained'] ?? false) class="rounded border-gray-300"> Not explained only</label></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($workOffices->isNotEmpty())<a href="{{ route('road-taxes.collections.import') }}" class="btn-secondary whitespace-nowrap"><x-icon name="upload" class="h-4 w-4" /> Import lodgements</a>@endif
        </div>
    </form>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="card card-body"><p class="text-sm text-gray-500">Collected</p><p class="text-xl font-semibold tabular-nums">{{ $n($totals['collected']) }}</p></div>
        <div class="card card-body"><p class="text-sm text-gray-500">Banked for those days</p><p class="text-xl font-semibold tabular-nums">{{ $n($totals['banked']) }}</p></div>
        <div class="card card-body"><p class="text-sm text-gray-500">Difference (banked less collected)</p><p @class(['text-xl font-semibold tabular-nums', 'text-red-700' => $totals['variance'] < -0.004])>{{ $n($totals['variance']) }}</p></div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">By office and day</h2><span class="text-xs text-gray-500">Days have {{ $grace }} day(s) to be banked</span></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Day</th><th>Office</th><th class="text-right">Fees</th><th class="text-right">Fines</th><th class="text-right">Banked</th><th class="text-right">Difference</th></tr></thead>
                    <tbody>
                    @forelse($days as $d)
                        @php $off = abs($d['variance']) > 0.004; $late = $off && ! $d['explained'] && $d['day'] <= $cutoff; @endphp
                        <tr @class(['bg-red-50' => $late])>
                            <td class="whitespace-nowrap">{{ \Carbon\CarbonImmutable::parse($d['day'])->format('D j M Y') }}</td>
                            <td>{{ $offices[$d['office']]->name ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ $n($d['papers']) }}</td>
                            <td class="text-right tabular-nums">{{ $n($d['fines']) }}</td>
                            <td class="text-right tabular-nums">{{ $n($d['banked']) }}</td>
                            <td class="text-right">
                                <span @class(['tabular-nums', 'font-medium text-red-700' => $d['variance'] < -0.004, 'text-gold-900' => $d['variance'] > 0.004])>{{ $off ? $n($d['variance']) : 'Matches' }}</span>
                                @if($d['explained'])<div class="text-xs text-gray-500">Explained: {{ $d['explained']->note }}</div>
                                @elseif($off && $canExplain($d['office']))
                                    <details class="text-left"><summary class="cursor-pointer text-right text-xs text-brand-700">Explain</summary>
                                        <form method="POST" action="{{ route('road-taxes.collections.explain') }}" class="mt-2 ml-auto w-60 space-y-2">@csrf
                                            <input type="hidden" name="revenue_centre_id" value="{{ $d['office'] }}"><input type="hidden" name="day" value="{{ $d['day'] }}">
                                            <label for="ex_{{ $d['office'] }}_{{ $d['day'] }}" class="sr-only">Explanation</label>
                                            <textarea id="ex_{{ $d['office'] }}_{{ $d['day'] }}" name="note" rows="2" required maxlength="500" placeholder="e.g. banked with the next day's takings" class="form-input"></textarea>
                                            <button class="btn-secondary btn-sm">Save</button></form></details>
                                @elseif($late)<div class="text-xs text-red-700">Not explained</div>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-gray-500">Nothing collected or banked in the period.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Lodgements</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>For the day</th><th>Office</th><th>Bank · reference</th><th>Banked on</th><th class="text-right">Amount</th><th></th></tr></thead>
                    <tbody>
                    @forelse($lodgements as $l)
                        <tr>
                            <td class="whitespace-nowrap">{{ $l->collection_date->format('j M Y') }}</td>
                            <td>{{ $l->office?->name }}@if($l->agent)<div class="text-xs text-gray-500">Agent {{ $l->agent->code }}</div>@endif</td>
                            <td>{{ $l->bank }}<div class="break-all font-mono text-xs text-gray-500">{{ $l->reference }}</div></td>
                            <td class="whitespace-nowrap">{{ $l->banked_on->format('j M Y') }}<div class="text-xs text-gray-500">{{ $l->source === 'import' ? 'Imported' : $l->recorder?->name }}</div></td>
                            <td class="text-right tabular-nums">{{ $n($l->amount) }}</td>
                            <td class="text-right">@if($canRemove($l))
                                <form method="POST" action="{{ route('road-taxes.collections.lodgements.destroy', $l) }}" onsubmit="return confirm('Remove this lodgement?')">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline">Remove</button></form>
                            @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-gray-500">No lodgements in the period.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>
        </div>

        <aside class="min-w-0 space-y-4">
            @if($workOffices->isNotEmpty())
                <form method="POST" action="{{ route('road-taxes.collections.lodgements.store') }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Record a lodgement</p>
                    <label for="l_office" class="form-label">Office</label><select id="l_office" name="revenue_centre_id" required class="form-input">@foreach($workOffices as $o)<option value="{{ $o->id }}" @selected((int) old('revenue_centre_id') === $o->id)>{{ $o->name }}</option>@endforeach</select>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="l_day" class="form-label">Collections of</label><input id="l_day" name="collection_date" type="date" required value="{{ old('collection_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input"></div>
                        <div><label for="l_banked" class="form-label">Banked on</label><input id="l_banked" name="banked_on" type="date" required value="{{ old('banked_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input"></div>
                    </div>
                    <label for="l_bank" class="form-label">Bank</label><input id="l_bank" name="bank" required maxlength="100" value="{{ old('bank') }}" class="form-input">
                    <label for="l_ref" class="form-label">Teller or bank reference</label><input id="l_ref" name="reference" required maxlength="100" value="{{ old('reference') }}" class="form-input">
                    <label for="l_amount" class="form-label">Amount (₦)</label><input id="l_amount" name="amount" type="number" step="0.01" min="0.01" required value="{{ old('amount') }}" class="form-input">
                    <label for="l_agent" class="form-label">Agent (if any)</label><select id="l_agent" name="road_agent_id" class="form-input"><option value="">None</option>@foreach($agents as $a)<option value="{{ $a->id }}">{{ $a->label() }}</option>@endforeach</select>
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @endif
            <section class="card card-body text-sm text-gray-600">
                <p>Collected = fees for papers issued plus fines paid, as recorded. Each day's takings should be banked within {{ $grace }} day(s) and recorded here against that day. A day that does not match is explained by the Area Revenue Controller or the Road Taxes manager.</p>
            </section>
        </aside>
    </div>
</x-app-layout>
