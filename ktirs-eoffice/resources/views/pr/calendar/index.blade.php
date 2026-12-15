<x-app-layout title="Publication calendar">
    <x-slot name="header">Publication calendar</x-slot>
    @include('pr.nav')
    @php $f = $edit; $prev = $month->copy()->subMonth()->format('Y-m'); $next = $month->copy()->addMonth()->format('Y-m'); @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <a href="{{ route('pr.calendar.index', ['month' => $prev] + array_filter(['channel' => $filters['channel'] ?? null])) }}" class="btn-secondary btn-sm" aria-label="Previous month">‹</a>
        <h2 class="min-w-36 text-center text-lg font-semibold">{{ $month->format('F Y') }}</h2>
        <a href="{{ route('pr.calendar.index', ['month' => $next] + array_filter(['channel' => $filters['channel'] ?? null])) }}" class="btn-secondary btn-sm" aria-label="Next month">›</a>
        <form method="GET" class="ml-2 flex items-center gap-2"><input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <select name="channel" aria-label="Channel" class="form-input py-1 text-sm" onchange="this.form.submit()"><option value="">All channels</option>@foreach($channels as $v => $l)<option value="{{ $v }}" @selected(($filters['channel'] ?? '') === $v)>{{ $l }}</option>@endforeach</select>
        </form>
        <span class="ml-auto text-sm text-gray-600">{{ $count }} {{ $count === 1 ? 'item' : 'items' }} this month{{ $late ? ' · ' : '' }}@if($late)<span class="font-medium text-red-700">{{ $late }} past {{ $late === 1 ? 'item' : 'items' }} not recorded</span>@endif</span>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            @forelse($days as $date => $items)
                @php $d = \Illuminate\Support\Carbon::parse($date); @endphp
                <section class="card" id="d{{ $d->format('Ymd') }}">
                    <div @class(['card-header flex items-center justify-between', 'bg-brand-50' => $d->isToday()])><h3 class="font-semibold">{{ $d->format('l j F') }}</h3>@if($d->isToday())<span class="badge bg-brand-100 text-brand-800">Today</span>@endif</div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($items as $i)
                            <li class="px-4 py-3">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p><span class="font-medium">{{ $i->time ?? 'Any time' }}</span> · {{ $i->channel->label() }}{{ $i->outlet ? ', '.$i->outlet : '' }}</p>
                                        <p>{{ $i->title }}</p>
                                        <p class="text-xs text-gray-500">{{ $i->assignee?->name ?? 'Nobody assigned' }}
                                            @if($i->campaign) · <a href="{{ route('pr.campaigns.show', $i->campaign) }}" class="text-brand-700 hover:underline">{{ $i->campaign->number }}</a>@endif
                                            @if($i->pressRelease) · <a href="{{ route('pr.releases.show', $i->pressRelease) }}" class="text-brand-700 hover:underline">{{ $i->pressRelease->number }}</a>@endif</p>
                                        @if($i->details)<p class="mt-1 whitespace-pre-line text-gray-600">{{ $i->details }}</p>@endif
                                        @if($i->outcome)<p class="mt-1 text-gray-700"><span class="text-gray-500">Outcome:</span> {{ $i->outcome }}</p>@endif
                                    </div>
                                    <span class="badge {{ $i->badgeClasses() }}">{{ $i->statusLabel() }}</span>
                                </div>
                                @if($officer)
                                    <form method="POST" action="{{ route('pr.calendar.record', $i) }}" class="mt-2 flex flex-wrap items-center gap-2">@csrf
                                        <select name="status" aria-label="Status" class="form-input w-auto py-1 text-sm">@foreach(\App\Models\PrCalendarItem::STATUSES as $v => $l)<option value="{{ $v }}" @selected($i->status === $v)>{{ $l }}</option>@endforeach</select>
                                        <input name="outcome" maxlength="500" value="{{ $i->outcome }}" aria-label="Outcome" placeholder="Outcome (e.g. aired 8:15 am)" class="form-input min-w-40 flex-1 py-1 text-sm">
                                        <button class="btn-secondary btn-sm">Record</button>
                                        <a href="{{ route('pr.calendar.index', ['month' => $month->format('Y-m'), 'edit' => $i->id]) }}#form" class="text-xs text-brand-700 hover:underline">Edit</a>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @empty
                <section class="card card-body text-sm text-gray-500">Nothing on the calendar for {{ $month->format('F Y') }}.</section>
            @endforelse
        </div>

        @if($officer)
            <aside class="order-first min-w-0 lg:order-none">
                <form method="POST" id="form" action="{{ $f ? route('pr.calendar.update', $f) : route('pr.calendar.store') }}" class="card card-body space-y-3 text-sm lg:sticky lg:top-4">@csrf
                    @if($f) @method('PUT') @endif
                    <p class="font-semibold">{{ $f ? 'Edit the item' : 'Add to the calendar' }}</p>
                    <div class="grid grid-cols-2 gap-2">
                        <x-form.input name="happens_on" type="date" label="Date" :value="$f?->happens_on?->toDateString() ?? ($month->isSameMonth(today()) ? today()->toDateString() : $month->toDateString())" required />
                        <x-form.input name="time" type="time" label="Time" :value="$f?->time" />
                    </div>
                    <x-form.select name="channel" label="Channel" :options="$channels" :value="$f?->channel" required />
                    <x-form.input name="title" label="What" :value="$f?->title" maxlength="255" required placeholder="e.g. Jingle: PAYE deadline" />
                    <x-form.input name="outlet" label="Outlet" :value="$f?->outlet" maxlength="200" placeholder="e.g. Vision FM" />
                    <div><label for="details" class="form-label">Details</label><textarea id="details" name="details" rows="2" maxlength="5000" class="form-input">{{ old('details', $f?->details) }}</textarea></div>
                    <x-form.select name="assigned_to" label="Officer" :options="$officers->pluck('name', 'id')->all()" :value="$f?->assigned_to ?? auth()->id()" placeholder="Nobody" />
                    <x-form.select name="campaign_id" label="Campaign" :options="$campaigns->mapWithKeys(fn ($c) => [$c->id => $c->number.': '.\Illuminate\Support\Str::limit($c->title, 40)])->all()" :value="$f?->campaign_id ?? request('campaign')" placeholder="None" />
                    <x-form.select name="press_release_id" label="Press release" :options="$releases->mapWithKeys(fn ($r) => [$r->id => $r->number.': '.\Illuminate\Support\Str::limit($r->title, 40)])->all()" :value="$f?->press_release_id" placeholder="None" />
                    <div class="flex gap-2"><button class="btn-primary btn-sm">{{ $f ? 'Save' : 'Add' }}</button>@if($f)<a href="{{ route('pr.calendar.index', ['month' => $month->format('Y-m')]) }}" class="btn-secondary btn-sm">Cancel</a>@endif</div>
                </form>
            </aside>
        @endif
    </div>
</x-app-layout>
