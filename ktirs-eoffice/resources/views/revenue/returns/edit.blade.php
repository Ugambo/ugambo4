@php $n = fn ($a) => \App\Http\Controllers\Revenue\ReturnController::naira($a); @endphp
<x-app-layout :title="'Return: '.$return->centre->name">
    <x-slot name="header">Collection return: {{ $return->centre->name }}, {{ $return->periodLabel() }}</x-slot>
    @include('revenue.partials.nav')

    @if($return->query_note && $return->status === \App\Enums\ReturnStatus::Queried)
        <div class="mb-4 rounded-md border-2 border-red-300 bg-red-50 p-4 text-sm text-red-900"><p class="font-semibold">Queried:</p><p class="whitespace-pre-line">{{ $return->query_note }}</p></div>
    @endif

    <form method="POST" action="{{ route('revenue.returns.update', $return) }}" enctype="multipart/form-data" class="space-y-4"
          x-data="{ lines: @js($heads->mapWithKeys(fn ($h) => [$h->id => ['c' => old('lines.'.$h->id.'.collected', isset($lines[$h->id]) ? (float) $lines[$h->id]->collected : ''), 'b' => old('lines.'.$h->id.'.banked', isset($lines[$h->id]) ? (float) $lines[$h->id]->banked : '')]])),
                    total(k) { return Object.values(this.lines).reduce((s, l) => s + (parseFloat(l[k]) || 0), 0) },
                    fmt(v) { return '₦' + v.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
        @csrf @method('PUT')
        <section class="card">
            <div class="card-header"><h3 class="font-semibold">Amounts for {{ $return->periodLabel() }}</h3><span class="text-sm text-gray-500">In naira. Leave a line blank if nothing was collected.</span></div>
            <div class="relative overflow-x-auto">
            <table class="table">
                <thead><tr><th>Tax head</th><th class="hidden text-right sm:table-cell">Target</th><th>Collected</th><th>Paid into the bank</th><th class="hidden sm:table-cell">Receipts issued</th><th class="hidden md:table-cell">Note</th></tr></thead>
                <tbody>
                @foreach($heads as $h)
                    @php $l = $lines[$h->id] ?? null; @endphp
                    <tr>
                        <td class="font-medium">{{ $h->name }}</td>
                        <td class="hidden text-right text-gray-600 sm:table-cell">{{ isset($targets[$h->id]) ? $n($targets[$h->id]) : '—' }}</td>
                        <td><label class="sr-only" for="c{{ $h->id }}">{{ $h->name }}: collected</label>
                            <input id="c{{ $h->id }}" name="lines[{{ $h->id }}][collected]" type="number" step="0.01" min="0" inputmode="decimal" x-model="lines[{{ $h->id }}].c"
                                   value="{{ old('lines.'.$h->id.'.collected', $l ? (float) $l->collected : '') }}" class="form-input mt-0 w-28 text-right sm:w-36"></td>
                        <td><label class="sr-only" for="b{{ $h->id }}">{{ $h->name }}: banked</label>
                            <input id="b{{ $h->id }}" name="lines[{{ $h->id }}][banked]" type="number" step="0.01" min="0" inputmode="decimal" x-model="lines[{{ $h->id }}].b"
                                   value="{{ old('lines.'.$h->id.'.banked', $l ? (float) $l->banked : '') }}" class="form-input mt-0 w-28 text-right sm:w-36"></td>
                        <td class="hidden sm:table-cell"><label class="sr-only" for="r{{ $h->id }}">{{ $h->name }}: receipts</label>
                            <input id="r{{ $h->id }}" name="lines[{{ $h->id }}][receipts]" type="number" min="0" value="{{ old('lines.'.$h->id.'.receipts', $l?->receipts) }}" class="form-input mt-0 w-24 text-right"></td>
                        <td class="hidden md:table-cell"><label class="sr-only" for="n{{ $h->id }}">{{ $h->name }}: note</label>
                            <input id="n{{ $h->id }}" name="lines[{{ $h->id }}][note]" value="{{ old('lines.'.$h->id.'.note', $l?->note) }}" maxlength="255" class="form-input mt-0"></td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr class="font-semibold"><td>Total</td><td class="hidden text-right sm:table-cell">{{ $n(array_sum($targets)) }}</td><td x-text="fmt(total('c'))"></td><td x-text="fmt(total('b'))"></td><td class="hidden sm:table-cell"></td><td class="hidden md:table-cell"></td></tr></tfoot>
            </table>
            </div>
            <p class="px-4 py-3 text-sm" x-show="Math.abs(total('c') - total('b')) > 0.004" x-cloak>
                <span class="text-red-700">Not yet banked: <span x-text="fmt(total('c') - total('b'))"></span>.</span> Explain the difference in the remarks.</p>
        </section>

        <section class="card card-body space-y-4">
            <div><label for="remarks" class="form-label">Remarks and variance notes</label>
                <textarea id="remarks" name="remarks" rows="3" class="form-input" placeholder="Why collections are above or below target, money not yet banked, anything headquarters should know">{{ old('remarks', $return->remarks) }}</textarea></div>
            <div><label for="attachments" class="form-label">Bank statements, pay-in slips, schedules</label>
                <input id="attachments" name="attachments[]" type="file" multiple class="mt-1 block w-full text-sm">
                @if($return->attachments->isNotEmpty())<p class="form-help">Already attached: {{ $return->attachments->pluck('original_name')->join(', ') }}</p>@endif</div>
        </section>

        <div class="flex flex-wrap gap-2">
            <button name="intent" value="save" class="btn-secondary">Save (keep with the office)</button>
            @if($maySubmit)<button name="intent" value="submit" class="btn-primary" onclick="return confirm('Submit this return? You certify the figures are correct and agree with the bank.')">Save and submit</button>@endif
            <a href="{{ route('revenue.returns.show', $return) }}" class="btn-secondary">Cancel</a>
        </div>
        @unless($maySubmit)<p class="text-sm text-gray-600">The {{ $return->centre->isAreaOffice() ? 'Area Revenue Controller' : 'Director' }} ({{ $return->centre->submitter()?->name ?? 'post vacant' }}) submits it.</p>@endunless
    </form>
</x-app-layout>
