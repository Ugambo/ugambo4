@php use App\Enums\PlateStatus as PS; @endphp
<x-app-layout title="Number plates">
    <x-slot name="header">Number plate stock</x-slot>
    @include('road-taxes.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Stock by place</h2><span class="text-xs text-gray-500">Low: under {{ $low }} in stock</span></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Where</th><th>Category</th><th class="text-right">In stock</th><th class="text-right">Issued</th><th class="text-right">Damaged or lost</th></tr></thead>
                    <tbody>
                    @forelse(collect($summary)->sortBy(fn ($c, $place) => $place === 0 ? '' : ($offices[$place]->name ?? '')) as $place => $cats)
                        @foreach($categories as $cat)
                            @continue(! isset($cats[$cat->value]))
                            @php $s = $cats[$cat->value]; $in = $s[PS::InStock->value] ?? 0; @endphp
                            <tr>
                                <td>{{ $place === 0 ? 'Headquarters' : ($offices[$place]->name ?? '—') }}</td>
                                <td>{{ $cat->label() }}</td>
                                <td class="text-right tabular-nums">{{ number_format($in) }}@if($place !== 0 && $in < $low) <span class="badge ml-1 bg-gold-100 text-gold-900">Low</span>@endif</td>
                                <td class="text-right tabular-nums">{{ number_format($s[PS::Issued->value] ?? 0) }}</td>
                                <td class="text-right tabular-nums">{{ number_format(($s[PS::Damaged->value] ?? 0) + ($s[PS::Lost->value] ?? 0)) }}</td>
                            </tr>
                        @endforeach
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-500">No plates on record.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Find a plate</h2></div>
                <form method="GET" class="grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 sm:grid-cols-4">
                    <div class="col-span-2"><label for="q" class="form-label">Plate number</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input font-mono uppercase"></div>
                    <div><label for="status" class="form-label">Status</label><select id="status" name="status" class="form-input"><option value="">Any</option>@foreach($statuses as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
                    <div class="flex items-end"><button class="btn-secondary">Find</button></div>
                </form>
                @if($found)
                    <div class="overflow-x-auto border-t border-gray-100"><table class="table">
                        <thead><tr><th>Plate</th><th>Category</th><th>Where</th><th>Status</th><th>Vehicle</th><th></th></tr></thead>
                        <tbody>
                        @forelse($found as $p)
                            <tr>
                                <td class="whitespace-nowrap font-mono">{{ $p->number }}</td>
                                <td>{{ $p->category->label() }}</td>
                                <td>{{ $p->placeLabel() }}@if($p->sent_on)<div class="text-xs text-gray-500">Sent {{ $p->sent_on->format('j M Y') }}</div>@endif</td>
                                <td><span class="badge {{ $p->status->badgeClasses() }}">{{ $p->status->label() }}</span>@if($p->note)<div class="text-xs text-gray-500">{{ $p->note }}</div>@endif</td>
                                <td>@if($p->vehicle)<a href="{{ route('road-taxes.vehicles.show', $p->vehicle) }}" class="text-brand-700 hover:underline">{{ $p->vehicle->owner_name }}</a><div class="text-xs text-gray-500">{{ $p->issued_on?->format('j M Y') }}</div>@else — @endif</td>
                                <td class="text-right">
                                    @if($canWriteOff($p))
                                        <details class="text-left"><summary class="cursor-pointer text-xs text-red-700">Damaged or lost</summary>
                                            <form method="POST" action="{{ route('road-taxes.plates.write-off', $p) }}" class="mt-2 w-56 space-y-2">@csrf
                                                <label for="wo_status_{{ $p->id }}" class="sr-only">What happened</label>
                                                <select id="wo_status_{{ $p->id }}" name="status" class="form-input"><option value="damaged">Damaged</option><option value="lost">Lost</option></select>
                                                <label for="wo_note_{{ $p->id }}" class="sr-only">Note</label><input id="wo_note_{{ $p->id }}" name="note" required maxlength="250" placeholder="What happened?" class="form-input">
                                                <button class="btn-secondary btn-sm">Record</button></form></details>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-6 text-center text-gray-500">No plates match.</td></tr>
                        @endforelse
                        </tbody>
                    </table></div>
                    <div class="px-4 py-3">{{ $found->links() }}</div>
                @endif
            </section>

            @if($batches->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Deliveries received</h2></div>
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th>Received</th><th>Reference</th><th>Plates</th><th class="text-right">Quantity</th><th>By</th></tr></thead>
                        <tbody>
                        @foreach($batches as $b)
                            <tr><td class="whitespace-nowrap">{{ $b->received_on->format('j M Y') }}</td><td>{{ $b->reference }}</td><td><span class="font-mono text-xs">{{ $b->description }}</span><div class="text-xs text-gray-500">{{ $b->category->label() }}</div></td>
                                <td class="text-right tabular-nums">{{ number_format($b->quantity) }}</td><td>{{ $b->receiver?->name }}</td></tr>
                        @endforeach
                        </tbody>
                    </table></div>
                </section>
            @endif
        </div>

        <aside class="min-w-0 space-y-4">
            @if($isManager)
                <form method="POST" action="{{ route('road-taxes.plates.receive') }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Receive plates from the Store</p>
                    <label for="r_ref" class="form-label">Store issue voucher or delivery reference</label><input id="r_ref" name="reference" required maxlength="100" value="{{ old('reference') }}" class="form-input">
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="r_on" class="form-label">Received on</label><input id="r_on" name="received_on" type="date" required value="{{ old('received_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input"></div>
                        <div><label for="r_cat" class="form-label">Category</label><select id="r_cat" name="category" class="form-input">@foreach($categories as $c)<option value="{{ $c->value }}" @selected(old('category') === $c->value)>{{ $c->label() }}</option>@endforeach</select></div>
                        <div><label for="r_prefix" class="form-label">Prefix</label><input id="r_prefix" name="prefix" required maxlength="10" value="{{ old('prefix', 'KTN') }}" class="form-input font-mono uppercase"></div>
                        <div><label for="r_suffix" class="form-label">Suffix</label><input id="r_suffix" name="suffix" maxlength="10" value="{{ old('suffix') }}" placeholder="e.g. AA" class="form-input font-mono uppercase"></div>
                        <div><label for="r_from" class="form-label">From number</label><input id="r_from" name="from" type="number" min="0" required value="{{ old('from', 1) }}" class="form-input"></div>
                        <div><label for="r_to" class="form-label">To number</label><input id="r_to" name="to" type="number" min="0" required value="{{ old('to') }}" class="form-input"></div>
                    </div>
                    <p class="text-xs text-gray-500">e.g. KTN, 1 to 500, AA gives KTN 001 AA to KTN 500 AA.</p>
                    <label for="r_note" class="form-label">Note</label><input id="r_note" name="note" maxlength="250" value="{{ old('note') }}" class="form-input">
                    <button class="btn-primary btn-sm">Receive</button>
                </form>

                <form method="POST" action="{{ route('road-taxes.plates.send') }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Send plates to an office</p>
                    <label for="s_office" class="form-label">Office</label><select id="s_office" name="revenue_centre_id" required class="form-input">@foreach($sendTo as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="s_cat" class="form-label">Category</label><select id="s_cat" name="category" class="form-input">@foreach($categories as $c)<option value="{{ $c->value }}">{{ $c->label() }}</option>@endforeach</select></div>
                        <div><label for="s_qty" class="form-label">How many</label><input id="s_qty" name="quantity" type="number" min="1" required class="form-input"></div>
                    </div>
                    <p class="text-xs text-gray-500">The lowest numbers at headquarters go first.</p>
                    <button class="btn-secondary btn-sm">Send</button>
                </form>
            @else
                <section class="card card-body text-sm text-gray-600">Plates come from the Store to headquarters and are sent to offices by the Road Taxes manager. A plate is issued when a vehicle is registered with it.</section>
            @endif
        </aside>
    </div>
</x-app-layout>
