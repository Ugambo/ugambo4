<x-app-layout title="Road taxes lists">
    <x-slot name="header">Road taxes lists</x-slot>
    @include('road-taxes.partials.nav')

    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="Lists">
        @foreach($lists as $key => $name)
            <a href="{{ route('road-taxes.lists.index', ['list' => $key]) }}" @class(['badge px-3 py-1', 'bg-brand-700 text-white' => $list === $key, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $list !== $key]) @if($list === $key) aria-current="page" @endif>{{ $name }}</a>
        @endforeach
    </nav>

    @error('entry')<div class="mb-4 rounded-md bg-red-50 px-4 py-2 text-sm text-red-800" role="alert">{{ $message }}</div>@enderror
    @error('is_active')<div class="mb-4 rounded-md bg-red-50 px-4 py-2 text-sm text-red-800" role="alert">{{ $message }}</div>@enderror

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <div class="overflow-x-auto"><table class="table">
                <thead><tr>
                    <th>Name</th>
                    @if($list === 'paper')<th>Short code</th><th>What it is</th>@endif
                    @if($list === 'vehicle_type')<th>Plate</th>@endif
                    <th class="text-right">In use</th><th>Status</th>@if($isManager)<th></th>@endif
                </tr></thead>
                <tbody>
                @foreach($entries as $e)
                    @php $n = $used[$e->code] ?? 0; @endphp
                    <tr @class(['text-gray-500' => ! $e->is_active])>
                        <td>{{ $e->label }}<div class="font-mono text-xs text-gray-500">{{ $e->code }}@if($e->is_builtin) · built in @endif</div></td>
                        @if($list === 'paper')
                            <td class="font-mono">{{ $e->shortCode() }}</td>
                            <td class="text-xs">{{ $e->forPerson() ? 'To a person' : 'For a vehicle' }}{{ $e->expires() ? ', runs out' : '' }}</td>
                        @endif
                        @if($list === 'vehicle_type')<td>{{ $e->plateCategory()->label() }}</td>@endif
                        <td class="text-right tabular-nums">{{ number_format($n) }}</td>
                        <td><span @class(['badge whitespace-nowrap', 'bg-brand-100 text-brand-800' => $e->is_active, 'bg-gray-100 text-gray-700' => ! $e->is_active])>{{ $e->is_active ? 'In use' : 'Switched off' }}</span></td>
                        @if($isManager)
                            <td class="text-right">
                                <details class="text-left">
                                    <summary class="cursor-pointer text-xs text-brand-700 hover:underline">Change</summary>
                                    <form method="POST" action="{{ route('road-taxes.lists.update', $e) }}" class="mt-2 w-64 space-y-2 text-sm">@csrf @method('PUT')
                                        <div><label for="l_{{ $e->id }}" class="form-label">Name</label><input id="l_{{ $e->id }}" name="label" required maxlength="120" value="{{ $e->label }}" class="form-input"></div>
                                        @if($list === 'paper')
                                            <div><label for="s_{{ $e->id }}" class="form-label">Short code (in paper numbers)</label><input id="s_{{ $e->id }}" name="short_code" maxlength="6" value="{{ $e->short_code }}" class="form-input font-mono uppercase"></div>
                                            @if(! $e->is_builtin && ! $n)
                                                <label class="flex items-center gap-2"><input type="checkbox" name="for_person" value="1" @checked($e->forPerson())> Issued to a person (not a vehicle)</label>
                                                <label class="flex items-center gap-2"><input type="checkbox" name="has_expiry" value="1" @checked($e->expires())> Runs out and is renewed</label>
                                            @endif
                                        @endif
                                        @if($list === 'vehicle_type')
                                            <div><label for="p_{{ $e->id }}" class="form-label">Plate normally taken</label><select id="p_{{ $e->id }}" name="plate_category" class="form-input">@foreach($plateCategories as $v => $l)<option value="{{ $v }}" @selected($e->plateCategory()->value === $v)>{{ $l }}</option>@endforeach</select></div>
                                        @endif
                                        <div><label for="o_{{ $e->id }}" class="form-label">Order</label><input id="o_{{ $e->id }}" name="sort_order" type="number" min="0" max="9999" value="{{ $e->sort_order }}" class="form-input w-24"></div>
                                        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($e->is_active)> In use (offered on forms)</label>
                                        <button class="btn-secondary btn-sm">Save</button>
                                    </form>
                                    @if(! $e->is_builtin && ! $n)
                                        <form method="POST" action="{{ route('road-taxes.lists.destroy', $e) }}" class="mt-2" onsubmit="return confirm('Remove {{ addslashes($e->label) }}?')">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline">Remove</button></form>
                                    @endif
                                </details>
                            </td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <p class="border-t border-gray-100 px-4 py-3 text-xs text-gray-500">
                A switched-off entry is no longer offered on forms; records that already use it keep it and still show its name.
                Built-in entries can be renamed and switched off but not removed. An entry added here can be removed until it is used.
                @if($list === 'paper') Changing a short code changes the numbers of papers issued from then on, not those already issued. @endif
                @if($list !== 'vehicle_type') Fees and fines are kept under <a href="{{ route('road-taxes.fees.index') }}" class="text-brand-700 hover:underline">Fees</a>. @endif
            </p>
        </section>

        @if($isManager)
            <aside class="min-w-0">
                <form method="POST" action="{{ route('road-taxes.lists.store') }}" class="card card-body space-y-2 text-sm">@csrf
                    <input type="hidden" name="list" value="{{ $list }}">
                    <p class="font-semibold">Add to {{ mb_strtolower($lists[$list]) }}</p>
                    <div><label for="n_label" class="form-label">Name</label><input id="n_label" name="label" required maxlength="120" value="{{ old('label') }}" class="form-input">@error('label')<p class="form-error">{{ $message }}</p>@enderror</div>
                    @if($list === 'paper')
                        <div><label for="n_short" class="form-label">Short code (optional)</label><input id="n_short" name="short_code" maxlength="6" value="{{ old('short_code') }}" class="form-input font-mono uppercase" placeholder="from the name">@error('short_code')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <label class="flex items-center gap-2"><input type="checkbox" name="for_person" value="1" @checked(old('for_person'))> Issued to a person (not a vehicle)</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="has_expiry" value="1" @checked(old('has_expiry'))> Runs out and is renewed</label>
                    @endif
                    @if($list === 'vehicle_type')
                        <div><label for="n_plate" class="form-label">Plate normally taken</label><select id="n_plate" name="plate_category" class="form-input">@foreach($plateCategories as $v => $l)<option value="{{ $v }}" @selected(old('plate_category') === $v)>{{ $l }}</option>@endforeach</select></div>
                    @else
                        <div class="grid grid-cols-2 gap-2">
                            <div><label for="n_amount" class="form-label">{{ $list === 'offence' ? 'Fine' : 'Fee' }} (₦, optional)</label><input id="n_amount" name="amount" type="number" step="0.01" min="0" value="{{ old('amount') }}" class="form-input">@error('amount')<p class="form-error">{{ $message }}</p>@enderror</div>
                            @if($list === 'paper')<div><label for="n_valid" class="form-label">Months valid</label><input id="n_valid" name="validity_months" type="number" min="1" max="120" value="{{ old('validity_months') }}" class="form-input"></div>@endif
                        </div>
                    @endif
                    <button class="btn-primary btn-sm">Add</button>
                </form>
            </aside>
        @endif
    </div>
</x-app-layout>
