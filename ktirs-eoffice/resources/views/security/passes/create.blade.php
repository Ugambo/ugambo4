<x-app-layout title="Ask for a gate pass">
    <x-slot name="header">Ask for a gate pass</x-slot>
    @include('security.nav')

    <form method="POST" action="{{ route('security.passes.store') }}" class="mx-auto max-w-3xl space-y-5" x-data="{ back: @jsv((bool) old('returnable', true)) }">@csrf
        <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="items" class="form-label">Items to take out<span class="text-red-600"> *</span></label>
                <textarea id="items" name="items" rows="4" required maxlength="5000" class="form-input" placeholder="One item per line, with the tag or serial number, e.g. HP laptop, tag KTIRS/ICT/0231">{{ old('items') }}</textarea>
                @error('items')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <x-form.select name="reason" label="Reason" :options="$reasons" required />
            <x-form.input name="destination" label="Taken to" maxlength="200" placeholder="e.g. vendor's workshop, Funtua area office" />
            <x-form.input name="carrier_name" label="Carried by (if not you)" maxlength="150" />
            <div class="space-y-2">
                <input type="hidden" name="returnable" value="0">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="returnable" value="1" x-model="back" class="rounded border-gray-300 text-brand-700"> It will be brought back</label>
                <div x-show="back" x-cloak><x-form.input name="expected_return_on" type="date" label="Back by" :min="today()->toDateString()" /></div>
            </div>
        </div>
        <p class="text-sm text-gray-600">{{ $approver ? 'It goes to '.$approver->name.' for approval.' : 'Nobody is recorded to approve your gate pass; ask the administrator.' }} Once approved, show the pass number (or the printout) to Security at the gate.</p>
        <div class="flex gap-2"><button class="btn-primary" @disabled(! $approver)>Send for approval</button><a href="{{ route('security.passes.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
