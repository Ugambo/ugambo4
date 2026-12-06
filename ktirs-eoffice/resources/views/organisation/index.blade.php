<x-app-layout title="Organisation">
    <x-slot name="header">Organisation chart</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">The Executive Chairman, the Directorates under their Executive Directors, the Departments under their Directors, and the
            Area Revenue Offices under Field Operations. Memos follow this chain upwards.</p>
        @can('manage organisation')
            <div class="flex gap-2">
                <a href="{{ route('admin.structure.export') }}" class="btn-secondary btn-sm">Download (CSV)</a>
                <a href="{{ route('admin.structure.import') }}" class="btn-secondary btn-sm">Import</a>
            </div>
        @endcan
    </div>

    {{-- The Executive Chairman and the units of their office --}}
    <section class="card mb-4">
        <div class="card-header bg-brand-900 text-white">
            <h3 class="font-semibold">Office of the Executive Chairman</h3>
            <span class="text-sm text-brand-100">{{ $ec?->name ?? 'Vacant' }}</span>
        </div>
        @if($ecUnits->isNotEmpty())
            <ul class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach($ecUnits as $u)
                    <li class="rounded-md border border-gray-200 p-3 text-sm">
                        <p class="font-medium">{{ $u->name }} <span class="font-mono text-xs text-gray-400">{{ $u->abbreviation }}</span></p>
                        <p class="text-gray-600">Head: {{ $u->head?->name ?? 'Vacant' }}</p>
                        <p class="text-xs text-gray-500">{{ (int) ($staff[$u->id] ?? 0) }} staff</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @foreach($directorates as $ed)
        <section class="card mb-4" x-data="{ open: true }">
            <button type="button" class="card-header w-full text-left" @click="open = !open" :aria-expanded="open">
                <div>
                    <h3 class="font-semibold">{{ $ed->name }} <span class="font-mono text-xs text-gray-400">{{ $ed->abbreviation }}</span></h3>
                    <p class="text-sm text-gray-600">Executive Director: {{ $ed->ed?->name ?? 'Vacant' }}</p>
                </div>
                <span class="text-gray-400" x-text="open ? '−' : '+'"></span>
            </button>
            <div x-show="open" class="grid grid-cols-1 gap-3 p-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach($ed->departments as $dept)
                    @php $units = $unitsByDept[$dept->id] ?? collect(); $offices = $units->where('type', 'area_office'); $plain = $units->where('type', '!=', 'area_office'); @endphp
                    <div class="rounded-md border border-gray-200 p-3 text-sm {{ $offices->isNotEmpty() ? 'md:col-span-2 xl:col-span-3' : '' }}">
                        <p class="font-medium">{{ $dept->name }} <span class="font-mono text-xs text-gray-400">{{ $dept->abbreviation }}</span></p>
                        <p class="text-gray-600">Director: {{ $dept->head?->name ?? 'Vacant' }} · {{ (int) ($staff[$dept->id] ?? 0) }} staff</p>
                        @if($plain->isNotEmpty())
                            <ul class="mt-2 space-y-0.5 border-l-2 border-gray-100 pl-3 text-gray-700">
                                @foreach($plain as $unit)<li>{{ $unit->name }} @if($unit->head)<span class="text-gray-500">— {{ $unit->head->name }}</span>@endif</li>@endforeach
                            </ul>
                        @endif
                        @if($offices->isNotEmpty())
                            <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $offices->count() }} Area Revenue Offices</p>
                            <ul class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach($offices as $office)
                                    <li class="rounded border border-gray-100 bg-gray-50 p-2">
                                        <p class="font-medium">{{ $office->name }}</p>
                                        @if($office->location)<p class="text-xs text-gray-500">{{ $office->location }}</p>@endif
                                        <p class="text-xs text-gray-600">Area Revenue Controller: {{ $office->head?->name ?? 'Vacant' }}</p>
                                        @php $desks = $desksByOffice[$office->id] ?? collect(); @endphp
                                        @if($desks->isNotEmpty())
                                            <p class="text-xs text-gray-500">Desks: {{ $desks->map(fn ($d) => trim(\Illuminate\Support\Str::after($d->name, '–')))->join(', ') }}</p>
                                        @endif
                                        <p class="text-xs text-gray-500">{{ (int) ($unitStaff[$office->id] ?? 0) + $desks->sum(fn ($d) => (int) ($unitStaff[$d->id] ?? 0)) }} staff</p>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endforeach
                @if($ed->departments->isEmpty())<p class="text-sm text-gray-500">No departments yet.</p>@endif
            </div>
        </section>
    @endforeach

    @if($others->isNotEmpty())
        <section class="card mb-4">
            <div class="card-header"><h3 class="font-semibold">Other departments</h3></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach($others as $d)<li class="px-4 py-2">{{ $d->name }} — Director: {{ $d->head?->name ?? 'Vacant' }}; reports to {{ $d->supervisingEd?->name }}</li>@endforeach
            </ul>
        </section>
    @endif
</x-app-layout>
