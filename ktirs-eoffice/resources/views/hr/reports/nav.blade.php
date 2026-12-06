<nav class="mb-4 flex flex-wrap gap-2 text-sm">
    @foreach(['hr.reports.strength' => 'Staff strength', 'hr.reports.retirements' => 'Retirements due', 'hr.staff.index' => 'Nominal roll', 'hr.leave.index' => 'Leave register', 'hr.postings.index' => 'Postings register'] as $r => $l)
        <a href="{{ route($r) }}" @class(['rounded-full px-3 py-1', 'bg-brand-700 text-white' => request()->routeIs($r), 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => ! request()->routeIs($r)])>{{ $l }}</a>
    @endforeach
</nav>
