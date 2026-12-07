<x-app-layout title="Record a refund claim">
    <x-slot name="header">Record a refund claim</x-slot>
    @include('tax-admin.partials.nav')

    <form method="POST" action="{{ route('tax-admin.refunds.store') }}" class="card mx-auto max-w-2xl">@csrf
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            <div class="sm:col-span-2"><label for="taxpayer_id" class="form-label">Taxpayer</label>
                <select id="taxpayer_id" name="taxpayer_id" required class="form-input"><option value="">Choose…</option>
                    @foreach($taxpayers as $t)<option value="{{ $t->id }}" @selected((int) old('taxpayer_id', $selected) === $t->id)>{{ $t->label() }}</option>@endforeach</select>
                @error('taxpayer_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="tax_head_id" class="form-label">Tax overpaid</label>
                <select id="tax_head_id" name="tax_head_id" class="form-input">@foreach($heads as $h)<option value="{{ $h->id }}" @selected((int) old('tax_head_id') === $h->id)>{{ $h->name }}</option>@endforeach</select></div>
            <div><label for="revenue_centre_id" class="form-label">Office</label>
                <select id="revenue_centre_id" name="revenue_centre_id" class="form-input">@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) old('revenue_centre_id') === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
            <div><label for="received_on" class="form-label">Received on</label><input id="received_on" name="received_on" type="date" required value="{{ old('received_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input">@error('received_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="amount_claimed" class="form-label">Amount claimed (₦)</label><input id="amount_claimed" name="amount_claimed" type="number" step="0.01" min="1" required value="{{ old('amount_claimed') }}" class="form-input">@error('amount_claimed')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="grounds" class="form-label">Grounds (how the tax was overpaid)</label><textarea id="grounds" name="grounds" rows="3" required maxlength="5000" class="form-input">{{ old('grounds') }}</textarea>@error('grounds')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Record</button>
            <a href="{{ route('tax-admin.refunds.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
