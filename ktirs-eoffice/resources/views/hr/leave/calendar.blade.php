<x-app-layout title="Leave calendar">
    <x-slot name="header">Leave calendar</x-slot>

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div class="flex items-center gap-2">
            <a href="{{ route('hr.leave.calendar', array_filter(['month' => $month->copy()->subMonth()->format('Y-m'), 'directorate' => $filters['directorate'] ?? null])) }}" class="btn-secondary btn-sm" aria-label="Previous month">‹</a>
            <h2 class="min-w-40 text-center text-lg font-semibold">{{ $month->format('F Y') }}</h2>
            <a href="{{ route('hr.leave.calendar', array_filter(['month' => $month->copy()->addMonth()->format('Y-m'), 'directorate' => $filters['directorate'] ?? null])) }}" class="btn-secondary btn-sm" aria-label="Next month">›</a>
        </div>
        <form method="GET" class="flex items-end gap-2">
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <div>
                <label for="directorate" class="form-label">Directorate</label>
                <select id="directorate" name="directorate" class="form-input" onchange="this.form.submit()"><option value="">All</option>@foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }}</option>@endforeach</select>
            </div>
            <a href="{{ route('hr.leave.index') }}" class="btn-secondary">Register</a>
        </form>
    </div>

    <div class="card overflow-x-auto">
        <table class="min-w-full border-collapse text-xs">
            <thead>
                <tr>
                    <th class="sticky left-0 z-10 min-w-48 bg-gray-50 px-3 py-2 text-left font-semibold text-gray-600">Officer</th>
                    @foreach($days as $d)
                        <th @class(['w-7 px-0 py-2 text-center font-medium', 'bg-gray-100 text-gray-400' => $d->isWeekend(), 'bg-gray-50 text-gray-600' => ! $d->isWeekend(), 'ring-2 ring-inset ring-gold-400' => $d->isToday()])>
                            {{ $d->day }}<div class="text-[9px] font-normal">{{ substr($d->format('D'), 0, 1) }}</div>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
            @forelse($rows as $records)
                @php $staff = $records->first()->staff; @endphp
                <tr class="border-t border-gray-100">
                    <td class="sticky left-0 z-10 bg-white px-3 py-1.5">
                        <a href="{{ route('hr.staff.show', $staff) }}#leave" class="font-medium text-brand-800 hover:underline">{{ $staff->formalName() }}</a>
                        <div class="text-[10px] text-gray-500">{{ $staff->directorate?->abbreviation ?? 'Office of the EC' }}</div>
                    </td>
                    @foreach($days as $d)
                        @php $on = $records->first(fn ($r) => $r->start_date->lte($d) && $r->end_date->gte($d)); @endphp
                        <td @class(['h-8 border-l border-gray-50 p-0', 'bg-gray-50' => $d->isWeekend() && ! $on]) @if($on) title="{{ $on->type->name }}: {{ $on->start_date->format('j M') }} – {{ $on->end_date->format('j M') }}" @endif>
                            @if($on)<span @class(['block h-5 w-full', 'bg-teal-500' => ! $d->isWeekend(), 'bg-teal-200' => $d->isWeekend()])></span>@endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ $days->count() + 1 }}" class="px-3 py-6 text-center text-gray-500">Nobody is on leave in {{ $month->format('F Y') }}.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="mt-2 text-xs text-gray-500">Hover over a bar for the type of leave and dates. Weekends are shaded.</p>
</x-app-layout>
