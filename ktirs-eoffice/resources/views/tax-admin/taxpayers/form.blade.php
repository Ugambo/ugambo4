@php $editing = $taxpayer->exists; @endphp
<x-app-layout :title="$editing ? 'Edit '.$taxpayer->name : 'Add a taxpayer'">
    <x-slot name="header">{{ $editing ? 'Edit taxpayer' : 'Add a taxpayer' }}</x-slot>
    @include('tax-admin.partials.nav')

    <form method="POST" action="{{ $editing ? route('tax-admin.taxpayers.update', $taxpayer) : route('tax-admin.taxpayers.store') }}" class="card mx-auto max-w-3xl">
        @csrf @if($editing) @method('PUT') @endif
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            <div class="sm:col-span-2"><label for="name" class="form-label">Name</label><input id="name" name="name" required maxlength="200" value="{{ old('name', $taxpayer->name) }}" class="form-input">@error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="type" class="form-label">Kind</label>
                <select id="type" name="type" class="form-input">@foreach($types as $v => $l)<option value="{{ $v }}" @selected(old('type', $taxpayer->type?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="tin" class="form-label">TIN <span class="text-gray-500">(if known)</span></label><input id="tin" name="tin" maxlength="30" value="{{ old('tin', $taxpayer->tin) }}" class="form-input font-mono">@error('tin')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="phone" class="form-label">Phone</label><input id="phone" name="phone" maxlength="30" value="{{ old('phone', $taxpayer->phone) }}" class="form-input"></div>
            <div><label for="email" class="form-label">Email</label><input id="email" name="email" type="email" maxlength="150" value="{{ old('email', $taxpayer->email) }}" class="form-input">@error('email')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="address" class="form-label">Address</label><input id="address" name="address" maxlength="255" value="{{ old('address', $taxpayer->address) }}" class="form-input"></div>
            <div><label for="rc_number" class="form-label">RC number <span class="text-gray-500">(businesses)</span></label><input id="rc_number" name="rc_number" maxlength="30" value="{{ old('rc_number', $taxpayer->rc_number) }}" class="form-input"></div>
            <div><label for="revenue_centre_id" class="form-label">Tax office</label>
                <select id="revenue_centre_id" name="revenue_centre_id" class="form-input">@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) old('revenue_centre_id', $taxpayer->revenue_centre_id) === $o->id)>{{ $o->name }}</option>@endforeach</select>
                @error('revenue_centre_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="note" class="form-label">Notes</label><textarea id="note" name="note" rows="2" maxlength="2000" class="form-input">{{ old('note', $taxpayer->note) }}</textarea></div>
            @if($editing)
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $taxpayer->is_active)) class="rounded border-gray-300"> Active taxpayer</label>
            @endif
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Save</button>
            <a href="{{ $editing ? route('tax-admin.taxpayers.show', $taxpayer) : route('tax-admin.taxpayers.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
