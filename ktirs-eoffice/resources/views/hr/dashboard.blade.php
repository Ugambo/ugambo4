<x-app-layout title="HR overview">
    <x-slot name="header">Human Resources</x-slot>

    @php
        $cards = [
            ['In service', $tiles['in_service'], route('hr.staff.index'), 'border-brand-600 text-brand-700'],
            ['On leave today', $tiles['on_leave'], route('hr.leave.index', ['status' => 'current']), 'border-teal-500 text-teal-700'],
            ['Retiring within 12 months', $tiles['retiring_12'], route('hr.reports.retirements'), 'border-red-500 text-red-700'],
            ['Without a login', $tiles['without_account'], route('hr.staff.index', ['account' => 'no']), 'border-gold-500 text-gold-700'],
            ['Postings waiting', $tiles['scheduled_postings'], route('hr.postings.index', ['status' => 'scheduled']), 'border-violet-500 text-violet-700'],
            ['Leave & HR requests with me', $tiles['hr_items'], route('inbox.index'), 'border-slate-500 text-slate-700'],
        ];
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-500">{{ now()->format('l, j F Y') }}</p>
        @if($canManage)
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('hr.staff.import') }}" class="btn-secondary"><x-icon name="upload" class="h-4 w-4" /> Import staff</a>
                <a href="{{ route('hr.staff.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Register staff</a>
            </div>
        @endif
    </div>

    <section class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        @foreach($cards as [$label, $value, $url, $tone])
            <a href="{{ $url }}" class="card border-l-4 {{ $tone }} p-4 transition hover:shadow-md">
                <div class="text-3xl font-bold">{{ number_format($value) }}</div>
                <div class="mt-1 text-xs font-medium text-gray-600 sm:text-sm">{{ $label }}</div>
            </a>
        @endforeach
    </section>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="card xl:col-span-2">
            <div class="card-header"><h3 class="font-semibold">Leave applications and HR requests with me</h3><a href="{{ route('inbox.index') }}" class="text-sm text-brand-700 hover:underline">Inbox</a></div>
            <ul class="divide-y divide-gray-100">
                @forelse($hrInbox as $doc)
                    <li class="flex flex-wrap items-center gap-2 px-4 py-2.5 text-sm">
                        <span class="badge {{ $doc->type->badgeClasses() }}">{{ $doc->type->label() }}</span>
                        <a href="{{ route('documents.show', $doc) }}" class="font-medium text-brand-800 hover:underline">{{ $doc->subject }}</a>
                        <span class="text-xs text-gray-500">{{ $doc->creator?->name }} · {{ $doc->held_since?->diffForHumans() }}</span>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-sm text-gray-500">Nothing waiting for you.</li>
                @endforelse
            </ul>
        </section>

        <section class="card">
            <div class="card-header"><h3 class="font-semibold">On leave today</h3><a href="{{ route('hr.leave.calendar') }}" class="text-sm text-brand-700 hover:underline">Calendar</a></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse($onLeave as $l)
                    <li class="px-4 py-2.5"><a href="{{ route('hr.staff.show', $l->staff) }}#leave" class="font-medium text-brand-800 hover:underline">{{ $l->staff->displayName() }}</a>
                        <span class="block text-xs text-gray-500">{{ $l->type->name }} · back {{ $l->resumption_date->format('D j M') }}</span></li>
                @empty
                    <li class="px-4 py-6 text-center text-gray-500">Nobody.</li>
                @endforelse
            </ul>
        </section>

        <section class="card xl:col-span-2">
            <div class="card-header"><h3 class="font-semibold">Staff strength by directorate</h3><a href="{{ route('hr.reports.strength') }}" class="text-sm text-brand-700 hover:underline">Full report</a></div>
            <div class="card-body space-y-2">
                @php $max = max(1, $byDirectorate->max('total') ?? 1); @endphp
                @forelse($byDirectorate as $row)
                    <div class="text-sm">
                        <div class="flex justify-between"><span class="truncate">{{ $row['name'] }}</span><span class="font-semibold">{{ $row['total'] }}</span></div>
                        <div class="mt-1 flex h-2 overflow-hidden rounded bg-gray-100" title="{{ $row['male'] }} male, {{ $row['female'] }} female">
                            <span class="bg-brand-600" style="width: {{ round($row['male'] / $max * 100, 1) }}%"></span>
                            <span class="bg-gold-500" style="width: {{ round($row['female'] / $max * 100, 1) }}%"></span>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">No staff records yet.</p>
                @endforelse
                @if($byDirectorate->isNotEmpty())
                    <p class="pt-1 text-xs text-gray-500"><span class="mr-1 inline-block h-2 w-3 rounded bg-brand-600"></span>Male <span class="ml-3 mr-1 inline-block h-2 w-3 rounded bg-gold-500"></span>Female</p>
                @endif
            </div>
        </section>

        <div class="space-y-6">
            <section class="card">
                <div class="card-header"><h3 class="font-semibold">Retiring soon</h3><a href="{{ route('hr.reports.retirements') }}" class="text-sm text-brand-700 hover:underline">All</a></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($retiring as $r)
                        <li class="px-4 py-2.5"><a href="{{ route('hr.staff.show', $r) }}" class="font-medium text-brand-800 hover:underline">{{ $r->displayName() }}</a>
                            <span @class(['block text-xs', 'text-red-700' => $r->retirementDate()->isPast(), 'text-gray-500' => ! $r->retirementDate()->isPast()])>{{ $r->retirementDate()->format('j M Y') }}{{ $r->retirementDate()->isPast() ? ' (overdue)' : '' }}</span></li>
                    @empty
                        <li class="px-4 py-6 text-center text-gray-500">None in the next 12 months.</li>
                    @endforelse
                </ul>
            </section>
            <section class="card">
                <div class="card-header"><h3 class="font-semibold">Postings waiting</h3><a href="{{ route('hr.postings.index', ['status' => 'scheduled']) }}" class="text-sm text-brand-700 hover:underline">All</a></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($upcomingPostings as $p)
                        <li class="px-4 py-2.5"><a href="{{ route('hr.staff.show', $p->staff) }}#history" class="font-medium text-brand-800 hover:underline">{{ $p->staff->displayName() }}</a>
                            <span class="block text-xs text-gray-500">To {{ \App\Models\Posting::unitLabel($p->toDirectorate, $p->toDepartment) }} on {{ $p->effective_date->format('j M Y') }}</span></li>
                    @empty
                        <li class="px-4 py-6 text-center text-gray-500">None.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-app-layout>
