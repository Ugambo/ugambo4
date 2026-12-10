<x-app-layout title="Raise a purchase request">
    <x-slot name="header">Raise a purchase request</x-slot>
    @include('procurement.partials.nav')

    @php
        $oldLines = old('lines', [['description' => '', 'unit' => '', 'quantity' => '1', 'estimated_unit_cost' => '']]);
    @endphp
    <form method="POST" action="{{ route('procurement.requests.store') }}" enctype="multipart/form-data" class="card card-body max-w-4xl space-y-4 text-sm"
          x-data="{ lines: @js(array_values($oldLines)), total() { return this.lines.reduce((t, l) => t + (parseFloat(l.quantity) || 0) * (parseFloat(l.estimated_unit_cost) || 0), 0) } }">@csrf
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div><label for="kind" class="form-label">For</label>
                <select id="kind" name="kind" required class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind', 'goods') === $v)>{{ $l }}</option>@endforeach</select>
                @error('kind')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="title" class="form-label">What is needed</label><input id="title" name="title" required maxlength="255" value="{{ old('title') }}" placeholder="For example: Office chairs for the new Funtua office" class="form-input">
                @error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div><label for="justification" class="form-label">Why it is needed</label><textarea id="justification" name="justification" rows="4" required maxlength="10000" class="form-input">{{ old('justification') }}</textarea>
            @error('justification')<p class="form-error">{{ $message }}</p>@enderror</div>

        <fieldset>
            <legend class="form-label">Items</legend>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Description</th><th class="w-24">Unit</th><th class="w-24">Quantity</th><th class="w-36">Estimated unit cost (₦)</th><th class="w-32 text-right">Amount (₦)</th><th class="w-8"></th></tr></thead>
                <tbody>
                <template x-for="(line, i) in lines" :key="i">
                    <tr>
                        <td><input :name="`lines[${i}][description]`" x-model="line.description" maxlength="250" class="form-input" aria-label="Description"></td>
                        <td><input :name="`lines[${i}][unit]`" x-model="line.unit" maxlength="30" placeholder="each" class="form-input" aria-label="Unit"></td>
                        <td><input :name="`lines[${i}][quantity]`" x-model="line.quantity" type="number" min="0" step="0.01" class="form-input" aria-label="Quantity"></td>
                        <td><input :name="`lines[${i}][estimated_unit_cost]`" x-model="line.estimated_unit_cost" type="number" min="0" step="0.01" class="form-input" aria-label="Estimated unit cost"></td>
                        <td class="text-right" x-text="((parseFloat(line.quantity) || 0) * (parseFloat(line.estimated_unit_cost) || 0)).toLocaleString('en-NG', { minimumFractionDigits: 2 })"></td>
                        <td><button type="button" x-show="lines.length > 1" x-on:click="lines.splice(i, 1)" class="text-gray-400 hover:text-red-600" aria-label="Remove line"><x-icon name="x" class="h-4 w-4" /></button></td>
                    </tr>
                </template>
                </tbody>
                <tfoot><tr><td colspan="4" class="text-right font-medium">Estimated total</td><td class="text-right font-semibold" x-text="total().toLocaleString('en-NG', { minimumFractionDigits: 2 })"></td><td></td></tr></tfoot>
            </table></div>
            <button type="button" x-on:click="lines.push({ description: '', unit: '', quantity: '1', estimated_unit_cost: '' })" class="btn-secondary btn-sm mt-2"><x-icon name="plus" class="h-4 w-4" /> Add a line</button>
            @error('lines')<p class="form-error">{{ $message }}</p>@enderror
        </fieldset>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="budget_line_id" class="form-label">Budget line</label>
                <select id="budget_line_id" name="budget_line_id" class="form-input"><option value="">Choose…</option>
                    @foreach($lines as $l)<option value="{{ $l['id'] }}" @selected(old('budget_line_id') == $l['id'])>{{ $l['label'] }} · ₦{{ number_format($l['available'], 2) }} left</option>@endforeach</select>
                @error('budget_line_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="needed_by" class="form-label">Needed by (optional)</label><input id="needed_by" name="needed_by" type="date" value="{{ old('needed_by') }}" class="form-input">
                @error('needed_by')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div><label for="attachments" class="form-label">Papers (optional): specifications, a pro-forma invoice, pictures</label><input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">
            @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>

        <p class="rounded bg-gray-50 p-3 text-xs text-gray-600">
            {{ $recommender ? 'It goes first to '.$recommender->name.', the head of your unit, to recommend. ' : '' }}
            It is then approved by the Director of your department up to ₦{{ number_format($limits['director']) }}, by the Executive Director up to ₦{{ number_format($limits['ed']) }},
            and by the Executive Chairman above that. Once approved, Procurement checks whether Stores holds it, then collects quotations.
        </p>
        <div class="flex flex-wrap gap-2"><button class="btn-primary">Send the request</button><a href="{{ route('procurement.requests.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
