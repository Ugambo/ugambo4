@php $editing = $assessment->exists; @endphp
<x-app-layout :title="$editing ? 'Edit '.$assessment->number : 'Raise an assessment'">
    <x-slot name="header">{{ $editing ? 'Edit draft assessment' : 'Raise an assessment' }}</x-slot>
    @include('tax-admin.partials.nav')

    <form method="POST" action="{{ $editing ? route('tax-admin.assessments.update', $assessment) : route('tax-admin.assessments.store') }}" class="card mx-auto max-w-3xl">
        @csrf @if($editing) @method('PUT') @endif
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            <div class="sm:col-span-2"><label for="taxpayer_id" class="form-label">Taxpayer</label>
                @if($editing)
                    <p class="font-medium">{{ $assessment->taxpayer->label() }}</p>
                @else
                    <select id="taxpayer_id" name="taxpayer_id" required class="form-input"><option value="">Choose…</option>
                        @foreach($taxpayers as $t)<option value="{{ $t->id }}" @selected((int) old('taxpayer_id', $assessment->taxpayer_id) === $t->id)>{{ $t->label() }}</option>@endforeach</select>
                    <p class="mt-1 text-xs text-gray-500">Not listed? <a href="{{ route('tax-admin.taxpayers.create') }}" class="text-brand-700 underline">Add the taxpayer</a> first.</p>
                @endif
                @error('taxpayer_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="tax_head_id" class="form-label">Tax</label>
                <select id="tax_head_id" name="tax_head_id" class="form-input">@foreach($heads as $h)<option value="{{ $h->id }}" @selected((int) old('tax_head_id', $assessment->tax_head_id) === $h->id)>{{ $h->name }}</option>@endforeach</select></div>
            <div><label for="kind" class="form-label">Kind</label>
                <select id="kind" name="kind" class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(old('kind', $assessment->kind?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="year" class="form-label">Year of assessment</label><input id="year" name="year" type="number" required min="2000" max="{{ today()->year + 1 }}" value="{{ old('year', $assessment->year) }}" class="form-input">@error('year')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="revenue_centre_id" class="form-label">Tax office</label>
                <select id="revenue_centre_id" name="revenue_centre_id" class="form-input">@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) old('revenue_centre_id', $assessment->revenue_centre_id) === $o->id)>{{ $o->name }}</option>@endforeach</select>
                @error('revenue_centre_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="period_from" class="form-label">Period from <span class="text-gray-500">(optional)</span></label><input id="period_from" name="period_from" type="date" value="{{ old('period_from', $assessment->period_from?->toDateString()) }}" class="form-input"></div>
            <div><label for="period_to" class="form-label">Period to</label><input id="period_to" name="period_to" type="date" value="{{ old('period_to', $assessment->period_to?->toDateString()) }}" class="form-input">@error('period_to')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="income" class="form-label">Income assessed (₦) <span class="text-gray-500">(optional)</span></label><input id="income" name="income" type="number" step="0.01" min="0" value="{{ old('income', $assessment->income) }}" class="form-input"></div>
            <div><label for="amount" class="form-label">Tax payable (₦)</label><input id="amount" name="amount" type="number" step="0.01" min="1" required value="{{ old('amount', $assessment->amount) }}" class="form-input">@error('amount')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="basis" class="form-label">Basis of assessment <span class="text-gray-500">(printed on the notice)</span></label><textarea id="basis" name="basis" rows="3" maxlength="2000" class="form-input">{{ old('basis', $assessment->basis) }}</textarea></div>
            <div class="sm:col-span-2"><label for="note" class="form-label">Internal notes</label><textarea id="note" name="note" rows="2" maxlength="2000" class="form-input">{{ old('note', $assessment->note) }}</textarea></div>
        </div>
        <div class="flex flex-wrap items-center gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Save draft</button>
            <a href="{{ $editing ? route('tax-admin.assessments.show', $assessment) : route('tax-admin.assessments.index') }}" class="btn-secondary">Cancel</a>
            <span class="text-sm text-gray-500">A manager or a head over the office issues it.</span>
        </div>
    </form>
</x-app-layout>
