<x-app-layout title="Tax heads and offices">
    <x-slot name="header">Tax heads and offices</x-slot>
    @include('revenue.partials.nav')

    <div class="space-y-6">
        <section class="card" aria-labelledby="heads-h">
            <div class="card-header"><h3 id="heads-h" class="font-semibold">Tax heads</h3><span class="text-sm text-gray-500">The lines of every return and target</span></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Code</th><th>Name</th><th>Category</th><th>Order</th><th>In use</th><th></th></tr></thead>
                    <tbody>
                    @foreach($heads as $h)
                        <tr>
                            <td colspan="6" class="p-0">
                                <form method="POST" action="{{ route('revenue.setup.heads.update', $h) }}" class="grid grid-cols-[6rem_1fr_10rem_5rem_4rem_5rem] items-center gap-2 px-4 py-2">
                                    @csrf @method('PUT')
                                    <input name="code" value="{{ $h->code }}" aria-label="Code" class="form-input mt-0 font-mono text-xs">
                                    <input name="name" value="{{ $h->name }}" aria-label="Name" class="form-input mt-0 text-sm">
                                    <select name="category" aria-label="Category" class="form-input mt-0 text-sm">@foreach($categories as $v => $l)<option value="{{ $v }}" @selected($h->category->value === $v)>{{ $l }}</option>@endforeach</select>
                                    <input name="sort_order" type="number" min="0" value="{{ $h->sort_order }}" aria-label="Order" class="form-input mt-0 text-sm">
                                    <input name="is_active" type="checkbox" value="1" @checked($h->is_active) aria-label="In use" class="rounded border-gray-300">
                                    <button class="btn-secondary btn-sm">Save</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <form method="POST" action="{{ route('revenue.setup.heads.store') }}" class="flex flex-wrap items-end gap-2 border-t border-gray-100 px-4 py-3">
                @csrf <input type="hidden" name="is_active" value="1">
                <div><label for="h_code" class="form-label">Code</label><input id="h_code" name="code" required maxlength="12" class="form-input w-28"></div>
                <div class="flex-1"><label for="h_name" class="form-label">New tax head</label><input id="h_name" name="name" required class="form-input"></div>
                <div><label for="h_cat" class="form-label">Category</label><select id="h_cat" name="category" class="form-input">@foreach($categories as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                <button class="btn-primary">Add</button>
            </form>
        </section>

        <section class="card" aria-labelledby="centres-h">
            <div class="card-header"><h3 id="centres-h" class="font-semibold">Offices that send returns</h3><span class="text-sm text-gray-500">Area Revenue Offices and revenue departments at headquarters</span></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Code</th><th>Name</th><th>Area office / department</th><th>Order</th><th>Active</th><th></th></tr></thead>
                    <tbody>
                    @foreach($centres as $c)
                        <tr><td colspan="6" class="p-0">
                            <form method="POST" action="{{ route('revenue.setup.centres.update', $c) }}" class="grid grid-cols-[7rem_1fr_14rem_5rem_4rem_5rem] items-center gap-2 px-4 py-2">
                                @csrf @method('PUT')
                                <input name="code" value="{{ $c->code }}" aria-label="Code" class="form-input mt-0 font-mono text-xs">
                                <input name="name" value="{{ $c->name }}" aria-label="Name" class="form-input mt-0 text-sm">
                                @if($c->isAreaOffice())
                                    <input type="hidden" name="department_id" value="{{ $c->department_id }}"><span class="text-sm text-gray-600">{{ $c->unit?->name }} · {{ $c->directorate?->abbreviation }}</span>
                                @else
                                    <select name="directorate_id" aria-label="Department" class="form-input mt-0 text-sm">@foreach($departments as $d)<option value="{{ $d->id }}" @selected($c->directorate_id === $d->id)>{{ $d->name }}</option>@endforeach</select>
                                @endif
                                <input name="sort_order" type="number" min="0" value="{{ $c->sort_order }}" aria-label="Order" class="form-input mt-0 text-sm">
                                <input name="is_active" type="checkbox" value="1" @checked($c->is_active) aria-label="Active" class="rounded border-gray-300">
                                <button class="btn-secondary btn-sm">Save</button>
                            </form>
                        </td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <form method="POST" action="{{ route('revenue.setup.centres.store') }}" class="flex flex-wrap items-end gap-2 border-t border-gray-100 px-4 py-3">
                @csrf <input type="hidden" name="is_active" value="1">
                <div><label for="c_code" class="form-label">Code</label><input id="c_code" name="code" required maxlength="20" class="form-input w-28"></div>
                <div class="flex-1"><label for="c_name" class="form-label">New office</label><input id="c_name" name="name" required class="form-input"></div>
                <div><label for="c_unit" class="form-label">Area Revenue Office</label><select id="c_unit" name="department_id" class="form-input"><option value="">— headquarters —</option>@foreach($offices as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select></div>
                <div><label for="c_dept" class="form-label">or department</label><select id="c_dept" name="directorate_id" class="form-input"><option value="">—</option>@foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
                <button class="btn-primary">Add</button>
            </form>
            <p class="px-4 pb-3 text-xs text-gray-500">A new Area Revenue Office is first added in Admin → Units &amp; Area Offices, then here.</p>
        </section>
    </div>
</x-app-layout>
