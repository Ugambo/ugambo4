<x-app-layout title="My attendance">
    <x-slot name="header">My attendance</x-slot>
    @include('attendance.nav')

    @unless($staff)
        <div class="card p-6 text-sm text-gray-600">You have no HR record, so there is no attendance to show. Ask HR to link your account to your record.</div>
    @else
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card p-5">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <p class="text-xs uppercase tracking-wide text-gray-500">{{ today()->format('l j F Y') }}</p>
                        @if($today?->clock_in_at)
                            <p class="mt-1 text-2xl font-bold text-brand-800">In {{ $today->clock_in_at->format('H:i') }}@if($today->clock_out_at) · Out {{ $today->clock_out_at->format('H:i') }}@endif</p>
                            <p class="text-sm text-gray-600">
                                <span class="badge {{ $today->status->badgeClasses() }}">{{ $today->status->label() }}</span>
                                @if($today->late_minutes) {{ $today->late_minutes }} minutes late. @endif
                                @if($today->clock_out_at) Worked {{ $today->workedLabel() }}. @endif
                            </p>
                        @elseif($today)
                            <p class="mt-1 text-xl font-semibold"><span class="badge {{ $today->status->badgeClasses() }}">{{ $today->status->label() }}</span></p>
                        @else
                            <p class="mt-1 text-xl font-semibold text-gray-800">Not clocked in yet</p>
                        @endif
                        <p class="mt-1 text-xs text-gray-500">Hours {{ $hours[0] }} – {{ $hours[1] }}, with {{ $hours[2] }} minutes' grace.@unless($workingToday) Today is not a working day.@endunless @unless($mustClock) Your rank does not need to clock in, but you may.@endunless</p>
                    </div>
                    <div class="flex gap-2">
                        @if($device)
                            <p class="max-w-xs rounded-md bg-brand-50 px-3 py-2 text-sm text-brand-900"><x-icon name="clock" class="inline h-4 w-4" /> Clock in and out with your thumb on the fingerprint clock: {{ $device->placeLabel() }}.</p>
                        @elseif(! $today?->clock_in_at)
                            <form method="POST" action="{{ route('attendance.clock-in') }}">@csrf<button class="btn-primary px-6 py-3 text-base"><x-icon name="clock" class="h-5 w-5" /> Clock in</button></form>
                        @elseif(! $today->clock_out_at)
                            <form method="POST" action="{{ route('attendance.clock-out') }}">@csrf<button class="btn-secondary px-6 py-3 text-base"><x-icon name="logout" class="h-5 w-5" /> Clock out</button></form>
                        @endif
                    </div>
                </div>
                @error('clock')<p class="form-error mt-3">{{ $message }}</p>@enderror
            </section>

            @php $open = $exceptions->filter(fn ($e) => ! $e->isResolved()); @endphp
            @if($exceptions->isNotEmpty())
                <section class="card" id="exceptions">
                    <div class="card-header"><h2 class="font-semibold">To explain @if($open->count())<span class="badge bg-gold-100 text-gold-900">{{ $open->count() }}</span>@endif</h2></div>
                    <ul class="divide-y divide-gray-100">
                        @foreach($exceptions as $ex)
                            <li class="px-5 py-3 text-sm">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div><strong>{{ $ex->work_date->format('D j M') }}</strong>: {{ $ex->detail() }}</div>
                                    <span class="badge {{ $ex->badgeClasses() }}">{{ $ex->statusLabel() }}</span>
                                </div>
                                @if($ex->explanation)<p class="mt-1 text-gray-600">You said: {{ $ex->explanation }}</p>@endif
                                @if($ex->isResolved() && $ex->resolution_note)<p class="mt-1 text-gray-600">HR: {{ $ex->resolution_note }}</p>@endif
                                @unless($ex->isResolved())
                                    <form method="POST" action="{{ route('attendance.explain', $ex) }}" class="mt-2 flex flex-wrap items-start gap-2">
                                        @csrf
                                        <label for="ex{{ $ex->id }}" class="sr-only">Explanation</label>
                                        <textarea id="ex{{ $ex->id }}" name="explanation" rows="2" maxlength="1000" required class="form-input min-w-0 flex-1" placeholder="Why? (explain by {{ $ex->explain_by?->format('j M') }})">{{ $ex->explanation }}</textarea>
                                        <button class="btn-secondary btn-sm">{{ $ex->explanation ? 'Update' : 'Explain' }}</button>
                                    </form>
                                @endunless
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="card">
                <div class="card-header flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold">{{ $month->format('F Y') }}</h2>
                    <div class="flex items-center gap-1">
                        <a href="{{ route('attendance.index', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="btn-secondary btn-sm" aria-label="Previous month">‹</a>
                        @if($month->lt(today()->startOfMonth()))<a href="{{ route('attendance.index', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="btn-secondary btn-sm" aria-label="Next month">›</a>@endif
                    </div>
                </div>
                @if($summary)
                    <dl class="grid grid-cols-3 gap-3 border-b border-gray-100 px-5 py-3 text-center text-sm sm:grid-cols-6">
                        @foreach(['Present' => $summary['present'], 'Late' => $summary['late'], 'Absent' => $summary['absent'], 'Leave' => $summary['on_leave'], 'Outside' => $summary['outside'], 'Avg. arrival' => $summary['average_in'] ?? '—'] as $l => $v)
                            <div><dt class="text-xs text-gray-500">{{ $l }}</dt><dd class="text-lg font-semibold">{{ $v }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>Day</th><th>Status</th><th>In</th><th>Out</th><th>Worked</th><th class="hidden sm:table-cell">Remarks</th></tr></thead>
                        <tbody>
                        @forelse($days as $d)
                            <tr>
                                <td class="whitespace-nowrap">{{ $d->work_date->format('D j M') }}</td>
                                <td><span class="badge {{ $d->status->badgeClasses() }}">{{ $d->status->label() }}</span>@if($d->late_minutes)<div class="text-xs text-gray-500">{{ $d->late_minutes }} min late</div>@endif</td>
                                <td>{{ $d->clock_in_at?->format('H:i') ?? '—' }}</td>
                                <td>{{ $d->clock_out_at?->format('H:i') ?? '—' }}</td>
                                <td>{{ $d->workedLabel() }}</td>
                                <td class="hidden text-xs text-gray-500 sm:table-cell">{{ $d->attendance_device_id ? 'Fingerprint clock'.($d->remarks ? '. ' : '') : '' }}{{ $d->remarks }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-6 text-center text-gray-500">Nothing recorded in {{ $month->format('F') }}.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <aside class="space-y-6">
            <section class="card p-5">
                <h2 class="font-semibold">Official duty outside the office</h2>
                <p class="mt-1 text-xs text-gray-500">Out on official work and so not able to clock in? Say where, and {{ $confirmer?->name ?? 'your head' }} confirms it. Approved travel counts on its own.</p>
                @include('attendance.partials.outside-form', ['people' => collect()])
                @if($duties->isNotEmpty())
                    <ul class="mt-4 divide-y divide-gray-100 text-sm">
                        @foreach($duties as $duty)
                            <li class="py-2"><div class="flex justify-between gap-2"><span>{{ $duty->place }}</span><span class="badge {{ $duty->badgeClasses() }}">{{ $duty->statusLabel() }}</span></div><div class="text-xs text-gray-500">{{ $duty->datesLabel() }}</div></li>
                        @endforeach
                    </ul>
                    <a href="{{ route('attendance.outside') }}" class="mt-2 inline-block text-xs text-brand-700 hover:underline">All outside duty</a>
                @endif
            </section>
        </aside>
    </div>
    @endunless
</x-app-layout>
