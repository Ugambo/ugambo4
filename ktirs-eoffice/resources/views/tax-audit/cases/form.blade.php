<x-app-layout :title="$case->exists ? 'Edit '.$case->number : 'New audit case'">
    <x-slot name="header">{{ $case->exists ? 'Edit '.$case->number : ($plan ? 'Add a taxpayer to the plan: '.$plan->title : 'Open an audit case') }}</x-slot>
    @include('tax-audit.partials.nav')

    <form method="POST" action="{{ $case->exists ? route('tax-audit.cases.update', $case) : route('tax-audit.cases.store') }}" class="card mx-auto max-w-4xl">
        @csrf
        @if($case->exists) @method('PUT') @endif
        @if($plan && ! $case->exists)<input type="hidden" name="audit_plan_id" value="{{ $plan->id }}">@endif
        <div class="card-header"><h3 class="font-semibold">The taxpayer</h3><span class="text-sm text-gray-500">Typed in: taxpayers are not yet taken from the TMS</span></div>
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><label for="taxpayer_name" class="form-label">Name</label><input id="taxpayer_name" name="taxpayer_name" value="{{ old('taxpayer_name', $case->taxpayer_name) }}" required maxlength="200" class="form-input">@error('taxpayer_name')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="tin" class="form-label">TIN</label><input id="tin" name="tin" value="{{ old('tin', $case->tin) }}" maxlength="30" class="form-input font-mono"></div>
            <div><label for="taxpayer_type" class="form-label">Kind of taxpayer</label><select id="taxpayer_type" name="taxpayer_type" class="form-input">@foreach($taxpayerTypes as $v => $l)<option value="{{ $v }}" @selected(old('taxpayer_type', $case->taxpayer_type?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label for="address" class="form-label">Address</label><input id="address" name="address" value="{{ old('address', $case->address) }}" maxlength="255" class="form-input"></div>
            <div><label for="phone" class="form-label">Phone</label><input id="phone" name="phone" value="{{ old('phone', $case->phone) }}" maxlength="30" class="form-input"></div>
            <div><label for="revenue_centre_id" class="form-label">Tax office</label><select id="revenue_centre_id" name="revenue_centre_id" class="form-input"><option value="">—</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) old('revenue_centre_id', $case->revenue_centre_id) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        </div>
        <div class="card-header border-t border-gray-100"><h3 class="font-semibold">The audit</h3></div>
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><label for="selection_reason" class="form-label">Why this taxpayer was selected</label>
                <textarea id="selection_reason" name="selection_reason" rows="3" required maxlength="2000" class="form-input" placeholder="e.g. PAYE remitted fell by 40% while the staff count rose; no returns since 2023">{{ old('selection_reason', $case->selection_reason) }}</textarea>@error('selection_reason')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="audit_type" class="form-label">Kind of audit</label><select id="audit_type" name="audit_type" class="form-input">@foreach($auditTypes as $v => $l)<option value="{{ $v }}" @selected(old('audit_type', $case->audit_type?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div class="grid grid-cols-2 gap-3">
                <div><label for="period_from" class="form-label">Period from</label><input id="period_from" name="period_from" type="date" required value="{{ old('period_from', $case->period_from?->toDateString()) }}" class="form-input"></div>
                <div><label for="period_to" class="form-label">to</label><input id="period_to" name="period_to" type="date" required value="{{ old('period_to', $case->period_to?->toDateString()) }}" class="form-input">@error('period_to')<p class="form-error">{{ $message }}</p>@enderror</div>
            </div>
            <fieldset class="sm:col-span-2"><legend class="form-label">Taxes covered</legend>
                <div class="mt-1 grid grid-cols-1 gap-1 text-sm sm:grid-cols-3">
                    @foreach($taxHeads as $h)<label class="flex items-center gap-2"><input type="checkbox" name="tax_head_ids[]" value="{{ $h->id }}" @checked(in_array($h->id, old('tax_head_ids', $case->tax_head_ids ?? []))) class="rounded border-gray-300"> {{ $h->name }}</label>@endforeach
                </div></fieldset>
            @if($isManager && ! $case->exists)
                <div><label for="lead_id" class="form-label">Team lead</label><select id="lead_id" name="lead_id" class="form-input"><option value="">Assign later</option>@foreach($auditors as $u)<option value="{{ $u->id }}" @selected((int) old('lead_id') === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
                <div><label for="member_ids" class="form-label">Team members</label><select id="member_ids" name="member_ids[]" multiple size="4" class="form-input">@foreach($auditors as $u)<option value="{{ $u->id }}" @selected(in_array($u->id, old('member_ids', [])))>{{ $u->name }}</option>@endforeach</select>
                    <p class="mt-1 text-xs text-gray-500">Hold Ctrl (or ⌘) to choose more than one.</p></div>
            @endif
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">{{ $case->exists ? 'Save' : ($plan ? 'Add to the plan' : 'Open the case') }}</button>
            <a href="{{ $case->exists ? route('tax-audit.cases.show', $case) : ($plan ? route('tax-audit.plans.show', $plan) : route('tax-audit.cases.index')) }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
