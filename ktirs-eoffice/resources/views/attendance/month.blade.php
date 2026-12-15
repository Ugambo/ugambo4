<x-app-layout title="Monthly attendance register">
    <x-slot name="header">Monthly register</x-slot>
    @include('attendance.nav')

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div class="flex items-center gap-2">
            <a href="{{ route('attendance.month', array_filter(['month' => $month->copy()->subMonth()->format('Y-m'), 'directorate' => $filters['directorate'] ?? null])) }}" class="btn-secondary btn-sm" aria-label="Previous month">‹</a>
            <h2 class="min-w-40 text-center text-lg font-semibold">{{ $month->format('F Y') }}</h2>
            <a href="{{ route('attendance.month', array_filter(['month' => $month->copy()->addMonth()->format('Y-m'), 'directorate' => $filters['directorate'] ?? null])) }}" class="btn-secondary btn-sm" aria-label="Next month">›</a>
        </div>
        <form method="GET" class="flex items-end gap-2">
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <div><label for="directorate" class="form-label">Department</label><select id="directorate" name="directorate" class="form-input" data-autosubmit><option value="">All</option>@foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }}</option>@endforeach</select></div>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">CSV</a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="btn-secondary">PDF</a>
        </form>
    </div>

    <div class="card overflow-x-auto">
        <table class="min-w-full border-collapse text-xs">
            <thead>
                <tr>
                    <th class="sticky left-0 z-10 min-w-48 bg-gray-50 px-3 py-2 text-left font-semibold text-gray-600">Officer</th>
                    @foreach($days as $d)
                        <th @class(['w-7 px-0 py-2 text-center font-medium', 'bg-gray-100 text-gray-400' => ! $workingDays[$d->day], 'bg-gray-50 text-gray-600' => $workingDays[$d->day], 'ring-2 ring-inset ring-gold-400' => $d->isToday()])>{{ $d->day }}<div class="text-[9px] font-normal">{{ substr($d->format('D'), 0, 1) }}</div></th>
                    @endforeach
                    @foreach(['P', 'L', 'A', 'LV', 'OD'] as $h)<th class="w-8 bg-gray-50 px-1 py-2 text-center font-semibold text-gray-600">{{ $h }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
            @forelse($staff as $s)
                @php $row = $grid->get($s->id); $sum = $summary[$s->id]; @endphp
                <tr class="border-t border-gray-100">
                    <td class="sticky left-0 z-10 bg-white px-3 py-1.5"><span class="font-medium">{{ $s->formalName() }}</span><div class="text-[10px] text-gray-500">{{ $s->directorate?->abbreviation ?? 'Office of the EC' }}</div></td>
                    @foreach($days as $d)
                        @php $day = $row?->get($d->day); @endphp
                        <td @class(['h-8 border-l border-gray-50 p-0 text-center', 'bg-gray-50' => ! $workingDays[$d->day] && ! $day]) @if($day) title="{{ $day->status->label() }}{{ $day->clock_in_at ? ', in '.$day->clock_in_at->format('H:i') : '' }}{{ $day->clock_out_at ? ', out '.$day->clock_out_at->format('H:i') : '' }}" @endif>
                            @if($day)<span class="inline-block rounded px-0.5 text-[10px] font-semibold {{ $day->status->badgeClasses() }}">{{ $day->status->code() }}</span>@endif
                        </td>
                    @endforeach
                    @foreach(['present', 'late', 'absent', 'on_leave', 'outside'] as $k)<td class="border-l border-gray-100 text-center font-semibold">{{ $sum[$k] ?: '' }}</td>@endforeach
                </tr>
            @empty
                <tr><td colspan="{{ $days->count() + 6 }}" class="px-3 py-6 text-center text-gray-500">No officers.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="mt-2 text-xs text-gray-500">
        @foreach(\App\Enums\AttendanceStatus::cases() as $st)<strong>{{ $st->code() }}</strong> {{ $st->label() }}@if(! $loop->last) · @endif @endforeach. Hover over a code for the times. Shaded days are weekends and holidays.
    </p>
</x-app-layout>
