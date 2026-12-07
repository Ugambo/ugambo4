<x-app-layout title="Driver's licence or learner's permit">
    <x-slot name="header">Record a driver's licence or learner's permit</x-slot>
    @include('road-taxes.partials.nav')

    <form method="POST" action="{{ route('road-taxes.papers.person.store') }}" class="card mx-auto max-w-3xl"
          x-data="{ kind: @js(old('kind', 'drivers_licence')), fees: @js($fees),
                    hint() { const f = this.fees[this.kind]; return f && f.amount !== null ? 'Blank = ₦' + Number(f.amount).toLocaleString('en-NG', {minimumFractionDigits: 2}) + (f.expires_on ? ', to ' + f.expires_on : '') : 'Not in the fee schedule: enter it'; } }">@csrf
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><label for="kind" class="form-label">Paper</label><select id="kind" name="kind" x-model="kind" class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
            <div><label for="revenue_centre_id" class="form-label">Office</label><select id="revenue_centre_id" name="revenue_centre_id" required class="form-input">@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) old('revenue_centre_id') === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
            <div><label for="holder_name" class="form-label">Holder's name</label><input id="holder_name" name="holder_name" required value="{{ old('holder_name') }}" maxlength="200" class="form-input"></div>
            <div><label for="holder_phone" class="form-label">Phone</label><input id="holder_phone" name="holder_phone" value="{{ old('holder_phone') }}" maxlength="30" class="form-input"></div>
            <div><label for="issued_on" class="form-label">Issued on</label><input id="issued_on" name="issued_on" type="date" required value="{{ old('issued_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input"></div>
            <div><label for="expires_on" class="form-label">Expires (blank = by the schedule)</label><input id="expires_on" name="expires_on" type="date" value="{{ old('expires_on') }}" class="form-input"></div>
            <div><label for="amount" class="form-label">Fee (₦)</label><input id="amount" name="amount" type="number" step="0.01" min="0" value="{{ old('amount') }}" class="form-input"><p class="mt-1 text-xs text-gray-500" x-text="hint()"></p></div>
            <div><label for="receipt_reference" class="form-label">Receipt or payment reference</label><input id="receipt_reference" name="receipt_reference" required value="{{ old('receipt_reference') }}" maxlength="100" class="form-input"></div>
            <div><label for="road_agent_id" class="form-label">Agent (if any)</label><select id="road_agent_id" name="road_agent_id" class="form-input"><option value="">None</option>@foreach($agents as $a)<option value="{{ $a->id }}">{{ $a->label() }}</option>@endforeach</select></div>
            <div><label for="number" class="form-label">Licence or permit number (blank = next)</label><input id="number" name="number" value="{{ old('number') }}" maxlength="60" class="form-input"></div>
            <div class="sm:col-span-2"><label for="note" class="form-label">Note</label><input id="note" name="note" value="{{ old('note') }}" maxlength="250" class="form-input"></div>
        </div>
        <div class="flex flex-wrap gap-2 border-t border-gray-100 px-4 py-3"><button class="btn-primary">Record</button><a href="{{ route('road-taxes.papers.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
