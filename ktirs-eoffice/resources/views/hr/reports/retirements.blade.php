<x-app-layout title="Retirements due">
    <x-slot name="header">Retirements due</x-slot>
    @include('hr.reports.nav')

    <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" class="flex items-end gap-2">
            <div>
                <label for="months" class="form-label">Within</label>
                <select id="months" name="months" class="form-input" onchange="this.form.submit()">
                    @foreach([3, 6, 12, 24, 36] as $m)<option value="{{ $m }}" @selected($months === $m)>{{ $m }} months</option>@endforeach
                </select>
            </div>
        </form>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Export CSV</a>
    </div>
    <p class="mb-3 text-sm text-gray-600">Statutory retirement is the earlier of age {{ \App\Models\Setting::get('retirement_age', 60) }} and {{ \App\Models\Setting::get('max_service_years', 35) }} years after first appointment. Staff without a recorded date of birth or first appointment cannot be listed.</p>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Officer</th><th class="hidden md:table-cell">Directorate</th><th>Grade</th><th>Retires</th><th class="hidden sm:table-cell">By</th></tr></thead>
            <tbody>
            @forelse($rows as $r)
                @php $date = $r->retirementDate(); @endphp
                <tr>
                    <td><a href="{{ route('hr.staff.show', $r) }}" class="font-medium text-brand-800 hover:underline">{{ $r->formalName() }}</a><div class="text-xs text-gray-500">{{ $r->file_number }} · {{ $r->designation }}</div></td>
                    <td class="hidden md:table-cell">{{ $r->directorate?->abbreviation ?? 'Office of the EC' }}</td>
                    <td>{{ $r->gradeLabel() }}</td>
                    <td class="whitespace-nowrap">{{ $date->format('j M Y') }}<div @class(['text-xs', 'font-semibold text-red-700' => $date->isPast(), 'text-gray-500' => ! $date->isPast()])>{{ $date->isPast() ? 'Overdue' : $date->diffForHumans(['parts' => 2]) }}</div></td>
                    <td class="hidden sm:table-cell">{{ $basis($r) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">Nobody is due to retire within {{ $months }} months.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-app-layout>
