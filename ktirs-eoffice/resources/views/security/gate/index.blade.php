<x-app-layout title="Gate log">
    <x-slot name="header">Gate log</x-slot>
    @include('security.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header flex items-center justify-between"><h2 class="font-semibold">On the premises now</h2><span class="badge bg-sky-100 text-sky-800">{{ $inside->count() }}</span></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>In</th><th>Who</th><th>To see / purpose</th><th>Tag</th>@if($officer)<th></th>@endif</tr></thead>
                    <tbody>
                    @forelse($inside as $e)
                        <tr>
                            <td class="whitespace-nowrap">{{ $e->in_at->isToday() ? $e->in_at->format('H:i') : $e->in_at->format('j M, H:i') }}<div class="text-xs text-gray-500">{{ $e->gate }}</div></td>
                            <td class="min-w-40">{{ $e->name }}<div class="text-xs text-gray-500">{{ $e->kind->label() }}{{ $e->organisation ? ' · '.$e->organisation : '' }}{{ $e->plate_number ? ' · '.$e->plate_number : '' }}</div></td>
                            <td class="min-w-40">{{ $e->host?->name ?? '—' }}<div class="text-xs text-gray-500">{{ $e->purpose }}</div></td>
                            <td>{{ $e->tag_no ?: '—' }}</td>
                            @if($officer)<td><form method="POST" action="{{ route('security.gate.out', $e) }}">@csrf<button class="btn-secondary btn-sm whitespace-nowrap">Sign out</button></form></td>@endif
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-500">Nobody signed in.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <form method="GET" class="card grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-5">
                <div><label for="day" class="form-label">Day</label><input id="day" name="day" type="date" value="{{ $day->toDateString() }}" class="form-input"></div>
                <div><label for="fgate" class="form-label">Gate</label><select id="fgate" name="gate" class="form-input"><option value="">All</option>@foreach($gates as $g)<option @selected(($filters['gate'] ?? '') === $g)>{{ $g }}</option>@endforeach</select></div>
                <div><label for="fkind" class="form-label">Kind</label><select id="fkind" name="kind" class="form-input"><option value="">All</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
                <div><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, plate or tag" class="form-input"></div>
                <div class="flex items-end"><button class="btn-secondary">Show</button></div>
            </form>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Log for {{ $day->isToday() ? 'today' : $day->format('l j M Y') }}</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>In</th><th>Out</th><th>Who</th><th>To see / purpose</th><th>Items</th><th>Logged by</th></tr></thead>
                    <tbody>
                    @forelse($log as $e)
                        <tr>
                            <td class="whitespace-nowrap">{{ $e->in_at->format('H:i') }}<div class="text-xs text-gray-500">{{ $e->gate }}</div></td>
                            <td class="whitespace-nowrap">{{ $e->out_at ? ($e->out_at->isSameDay($e->in_at) ? $e->out_at->format('H:i') : $e->out_at->format('j M, H:i')) : '—' }}</td>
                            <td class="min-w-40">{{ $e->name }}<div class="text-xs text-gray-500">{{ $e->kind->label() }}{{ $e->organisation ? ' · '.$e->organisation : '' }}{{ $e->plate_number ? ' · '.$e->plate_number : '' }}{{ $e->phone ? ' · '.$e->phone : '' }}</div></td>
                            <td class="min-w-40">{{ $e->host?->name ?? '—' }}<div class="text-xs text-gray-500">{{ $e->purpose }}</div></td>
                            <td class="min-w-32 text-xs">{{ $e->items ?: '—' }}@if($e->gatePass)<div><a href="{{ route('security.passes.show', $e->gatePass) }}" class="text-brand-700 hover:underline">{{ $e->gatePass->number }}</a></div>@endif{{ $e->note ? ' · '.$e->note : '' }}</td>
                            <td class="text-xs">{{ $e->logger?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-gray-500">Nothing logged.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>
        </div>

        @if($officer)
            <aside class="order-first min-w-0 lg:order-none">
                <form method="POST" action="{{ route('security.gate.store') }}" class="card card-body space-y-3 text-sm lg:sticky lg:top-4" x-data="{ kind: @jsv(old('kind', 'visitor')) }">@csrf
                    <p class="font-semibold">Sign in at the gate</p>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="kind" class="form-label">Kind</label><select id="kind" name="kind" x-model="kind" class="form-input">@foreach($kinds as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                        <x-form.select name="gate" label="Gate" :options="array_combine($gates, $gates)" required />
                    </div>
                    <x-form.input name="name" label="Name (driver for a vehicle)" maxlength="150" required />
                    <div x-show="kind === 'vehicle' || kind === 'delivery' || kind === 'contractor'" x-cloak><x-form.input name="plate_number" label="Plate number" maxlength="20" /></div>
                    <x-form.input name="organisation" label="From (company or office)" maxlength="200" />
                    <x-form.input name="phone" label="Phone" maxlength="30" />
                    <x-form.select name="host_id" label="To see" :options="$staff->mapWithKeys(fn ($u) => [$u->id => $u->name.($u->designation ? ' ('.$u->designation.')' : '')])->all()" placeholder="Nobody in particular" />
                    <x-form.input name="purpose" label="Purpose" maxlength="300" required />
                    <x-form.input name="items" label="Items brought in" maxlength="500" />
                    <x-form.input name="tag_no" label="Visitor tag" maxlength="20" />
                    @if($passes->isNotEmpty())
                        <x-form.select name="gate_pass_id" label="Taking property out on a gate pass" :options="$passes->mapWithKeys(fn ($p) => [$p->id => $p->number.' ('.$p->requester?->name.')'])->all()" placeholder="No" />
                    @endif
                    <button class="btn-primary btn-sm">Sign in</button>
                </form>
            </aside>
        @endif
    </div>
</x-app-layout>
