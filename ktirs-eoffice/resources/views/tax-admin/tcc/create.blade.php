<x-app-layout title="Receive a TCC application">
    <x-slot name="header">Receive a TCC application</x-slot>
    @include('tax-admin.partials.nav')

    <form method="POST" action="{{ route('tax-admin.tcc.store') }}" enctype="multipart/form-data" class="card mx-auto max-w-2xl">@csrf
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            <div class="sm:col-span-2"><label for="taxpayer_id" class="form-label">Taxpayer</label>
                <select id="taxpayer_id" name="taxpayer_id" required class="form-input"><option value="">Choose…</option>
                    @foreach($taxpayers as $t)<option value="{{ $t->id }}" @selected((int) old('taxpayer_id', $selected) === $t->id)>{{ $t->label() }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-gray-500">Not listed? <a href="{{ route('tax-admin.taxpayers.create') }}" class="text-brand-700 underline">Add the taxpayer</a> first.</p>
                @error('taxpayer_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="received_on" class="form-label">Received on</label><input id="received_on" name="received_on" type="date" required value="{{ old('received_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input">@error('received_on')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="revenue_centre_id" class="form-label">Office</label>
                <select id="revenue_centre_id" name="revenue_centre_id" class="form-input">@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) old('revenue_centre_id') === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label for="purpose" class="form-label">Purpose <span class="text-gray-500">(optional)</span></label><input id="purpose" name="purpose" maxlength="200" value="{{ old('purpose') }}" placeholder="Government contract, travel, bank loan…" class="form-input"></div>
            <div class="sm:col-span-2"><label for="papers" class="form-label">Papers <span class="text-gray-500">(optional: the application letter, returns, receipts)</span></label><input id="papers" name="papers[]" type="file" multiple class="form-input">
                @error('papers')<p class="form-error">{{ $message }}</p>@enderror @error('papers.*')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="minute" class="form-label">Minute <span class="text-gray-500">(optional)</span></label><textarea id="minute" name="minute" rows="2" maxlength="2000" class="form-input">{{ old('minute') }}</textarea></div>
        </div>
        <div class="flex flex-wrap items-center gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Receive</button>
            <a href="{{ route('tax-admin.tcc.index') }}" class="btn-secondary">Cancel</a>
            <span class="text-sm text-gray-500">The file opens with you. The last three years are filled in from the assessments and receipts on record.</span>
        </div>
    </form>
</x-app-layout>
