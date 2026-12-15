@php $deptMap = $directorates->mapWithKeys(fn ($d) => [$d->id => $d->departments->map(fn ($dp) => ['id' => $dp->id, 'name' => $dp->name])->values()]); @endphp
<x-app-layout title="Nominal roll">
    <x-slot name="header">Nominal roll</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">
            {{ number_format($records->total()) }} {{ Str::plural('record', $records->total()) }}.
            @if($scopeNote){{ $scopeNote }}@endif
        </p>
        <div class="flex flex-wrap gap-2">
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Export CSV</a>
            @if($canManage)
                <a href="{{ route('hr.staff.import') }}" class="btn-secondary"><x-icon name="upload" class="h-4 w-4" /> Import</a>
                <a href="{{ route('hr.staff.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Register staff</a>
            @endif
        </div>
    </div>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-6"
          x-data="{ dir: @jsv((string) ($filters['directorate'] ?? '')), map: @jsv((object) collect($deptMap)->all()) }">
        <div class="col-span-2">
            <label for="q" class="form-label">Search</label>
            <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Name, file number, designation">
        </div>
        <div>
            <label for="directorate" class="form-label">Department</label>
            <select id="directorate" name="directorate" class="form-input" x-model="dir">
                <option value="">All</option>
                <option value="none">None (Office of the EC)</option>
                @foreach($directorates as $d)<option value="{{ $d->id }}">{{ $d->abbreviation }} — {{ $d->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="department" class="form-label">Unit</label>
            <select id="department" name="department" class="form-input" :disabled="!map[dir]">
                <option value="">All</option>
                <template x-for="d in (map[dir] || [])" :key="d.id">
                    <option :value="d.id" x-text="d.name" :selected="$str(d.id) === @jsv((string) ($filters['department'] ?? ''))"></option>
                </template>
            </select>
        </div>
        <div>
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input">
                @foreach(['active' => 'In service', 'all' => 'Everyone', 'left' => 'Left the service'] + collect(\App\Enums\StaffStatus::options())->except('active')->all() as $v => $l)
                    <option value="{{ $v }}" @selected(($filters['status'] ?? 'active') === $v)>{{ $l }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="rank" class="form-label">Rank</label>
            <select id="rank" name="rank" class="form-input">
                <option value="">All</option>
                @foreach(\App\Enums\Rank::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['rank'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="grade_from" class="form-label">Grade level</label>
            <div class="mt-1 flex items-center gap-1">
                <input id="grade_from" name="grade_from" type="number" min="1" max="17" value="{{ $filters['grade_from'] ?? '' }}" class="form-input mt-0" placeholder="from" aria-label="Grade from">
                <span class="text-gray-400">–</span>
                <input name="grade_to" type="number" min="1" max="17" value="{{ $filters['grade_to'] ?? '' }}" class="form-input mt-0" placeholder="to" aria-label="Grade to">
            </div>
        </div>
        <div>
            <label for="gender" class="form-label">Gender</label>
            <select id="gender" name="gender" class="form-input">
                <option value="">All</option>
                <option value="male" @selected(($filters['gender'] ?? '') === 'male')>Male</option>
                <option value="female" @selected(($filters['gender'] ?? '') === 'female')>Female</option>
            </select>
        </div>
        <div>
            <label for="employment_type" class="form-label">Employment</label>
            <select id="employment_type" name="employment_type" class="form-input">
                <option value="">All</option>
                @foreach(\App\Enums\EmploymentType::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['employment_type'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="account" class="form-label">Login account</label>
            <select id="account" name="account" class="form-input">
                <option value="">Any</option>
                <option value="yes" @selected(($filters['account'] ?? '') === 'yes')>Has a login</option>
                <option value="no" @selected(($filters['account'] ?? '') === 'no')>No login yet</option>
            </select>
        </div>
        <div class="col-span-2 flex items-end gap-2">
            <button class="btn-primary">Filter</button>
            <a href="{{ route('hr.staff.index') }}" class="btn-secondary">Clear</a>
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Name</th><th class="hidden md:table-cell">File no.</th><th>Grade</th><th class="hidden lg:table-cell">Posting</th><th class="hidden sm:table-cell">Status</th></tr></thead>
            <tbody>
            @forelse($records as $r)
                <tr>
                    <td>
                        <a href="{{ route('hr.staff.show', $r) }}" class="flex items-center gap-3">
                            <x-hr.avatar :staff="$r" size="h-9 w-9 text-xs" />
                            <span>
                                <span class="font-medium text-brand-800 hover:underline">{{ $r->formalName() }}</span>
                                <span class="block text-xs text-gray-500">{{ $r->designation ?: $r->rank->label() }}</span>
                                <span class="block text-xs text-gray-400 md:hidden">{{ $r->file_number }}</span>
                            </span>
                        </a>
                    </td>
                    <td class="hidden font-mono text-xs md:table-cell">{{ $r->file_number }}</td>
                    <td class="whitespace-nowrap">{{ $r->grade_level ? 'GL '.str_pad($r->grade_level, 2, '0', STR_PAD_LEFT) : '—' }}<div class="text-xs text-gray-500">{{ $r->rank->shortLabel() }}</div></td>
                    <td class="hidden lg:table-cell">{{ $r->directorate?->abbreviation ?? 'Office of the EC' }}@if($r->department)<div class="text-xs text-gray-500">{{ $r->department->name }}</div>@endif</td>
                    <td class="hidden sm:table-cell">
                        <span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span>
                        @if(! $r->user_id && ! $r->hasLeft())<div class="mt-1 text-[11px] text-gold-700">No login yet</div>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">No staff records match.@if($canManage) <a href="{{ route('hr.staff.create') }}" class="text-brand-700 underline">Register a staff member</a>.@endif</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $records->links() }}</div>
</x-app-layout>
