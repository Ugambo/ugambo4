@php $q = $offices->count() > 1 ? ['office' => $office->id] : []; @endphp
<x-app-layout title="Diary">
    <x-slot name="header">Diary · {{ \App\Support\Office::label($office) }}</x-slot>
    @include('diary.partials.nav')

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <a href="{{ route('diary.index', $q + ['week' => $monday->copy()->subWeek()->toDateString()]) }}" class="btn-secondary btn-sm" aria-label="Previous week">&larr;</a>
            <span class="font-medium text-gray-800">Week of {{ $monday->format('j M Y') }}</span>
            <a href="{{ route('diary.index', $q + ['week' => $monday->copy()->addWeek()->toDateString()]) }}" class="btn-secondary btn-sm" aria-label="Next week">&rarr;</a>
            @unless($monday->isSameDay(today()->startOfWeek()))<a href="{{ route('diary.index', $q) }}" class="text-brand-700 hover:underline">This week</a>@endunless
            <form method="GET" class="flex items-center gap-1">@if($q)<input type="hidden" name="office" value="{{ $office->id }}">@endif
                <label for="week" class="sr-only">Go to the week of</label><input id="week" type="date" name="week" value="{{ $monday->toDateString() }}" class="form-input py-1 text-sm" onchange="this.form.submit()"></form>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @include('diary.partials.office-switch')
            @if($manages)<a href="{{ route('diary.create') }}" class="btn-primary btn-sm">Add to the diary</a>@endif
        </div>
    </div>

    @if($manages && ($pending || $waiting))
        <div class="mb-4 flex flex-wrap gap-3 text-sm">
            @if($pending)<a href="{{ route('diary.requests.index') }}" class="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-amber-900 hover:bg-amber-100">{{ $pending }} appointment request{{ $pending === 1 ? '' : 's' }} to answer</a>@endif
            @if($waiting)<a href="{{ route('diary.visitors.index') }}" class="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-amber-900 hover:bg-amber-100">{{ $waiting }} visitor{{ $waiting === 1 ? '' : 's' }} waiting</a>@endif
        </div>
    @endif

    <div class="space-y-3">
        @foreach($days as $day)
            @php $d = $day['date']; @endphp
            <section @class(['card', 'ring-2 ring-brand-600' => $d->isToday()]) aria-labelledby="day-{{ $d->toDateString() }}">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-2">
                    <h3 id="day-{{ $d->toDateString() }}" class="font-semibold text-gray-900">{{ $d->format('l j M') }}@if($d->isToday()) <span class="badge bg-brand-100 text-brand-800">Today</span>@endif</h3>
                    <div class="flex gap-3 text-xs">
                        @if($manages)<a href="{{ route('diary.create', ['date' => $d->toDateString()]) }}" class="text-brand-700 hover:underline">Add</a>@endif
                        <a href="{{ route('diary.programme', $q + ['date' => $d->toDateString()]) }}" class="text-brand-700 hover:underline">Programme (PDF)</a>
                    </div>
                </div>
                @if($day['rows']->isEmpty())
                    <p class="px-4 py-3 text-sm text-gray-500">Nothing booked.</p>
                @else
                    <ul class="divide-y divide-gray-100">
                        @foreach($day['rows'] as $row)
                            @php $e = $row['entry']; $m = $row['meeting']; @endphp
                            <li @class(['flex flex-wrap gap-x-4 gap-y-1 px-4 py-2 text-sm sm:flex-nowrap', 'opacity-60' => $e && $e->isCancelled()])>
                                <div class="w-28 shrink-0 font-mono text-xs text-gray-700 sm:pt-0.5">
                                    @if($e && $e->isAway()) All day
                                    @elseif($e && $e->spansDays()) {{ $e->starts_at->isSameDay($d) ? 'From '.$e->starts_at->format('H:i') : ($e->ends_at->isSameDay($d) ? 'Until '.$e->ends_at->format('H:i') : 'All day') }}
                                    @elseif($e) {{ $e->timeRange() }}
                                    @else {{ $m->starts_at->format('H:i') }}
                                    @endif
                                </div>
                                <div class="min-w-0 flex-1">
                                    @if($e)
                                        <a href="{{ route('diary.entries.show', $e) }}" @class(['font-medium text-brand-700 hover:underline', 'line-through' => $e->isCancelled()])>{{ $e->title }}</a>
                                        <span class="badge {{ $e->kindClasses() }}">{{ $e->kindLabel() }}</span>
                                        @if($e->isCancelled())<span class="badge bg-gray-100 text-gray-600">Cancelled</span>@elseif($e->status === 'held')<span class="badge bg-green-100 text-green-800">Held</span>@endif
                                        <div class="text-xs text-gray-500">{{ collect([$e->with_whom, $e->location, $e->attendees->isNotEmpty() ? 'with '.$e->attendees->pluck('name')->implode(', ') : null])->filter()->implode(' · ') }}</div>
                                    @else
                                        <a href="{{ route('meetings.show', $m) }}" class="font-medium text-brand-700 hover:underline">{{ $m->title }}</a>
                                        <span class="badge bg-green-100 text-green-800">Committee meeting</span>
                                        <div class="text-xs text-gray-500">{{ $m->committee->name }} · {{ $m->venue }}</div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    </div>
    <p class="mt-3 text-xs text-gray-500">Committee meetings appear by themselves once their notice is sent. Weekends show only when something is booked.</p>
</x-app-layout>
