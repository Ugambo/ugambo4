<x-app-layout title="Incoming letters">
    <x-slot name="header">Incoming letters register</x-slot>

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
        @foreach([['Logged today', $stats['today'], 'border-brand-600', null], ['This month', $stats['month'], 'border-sky-500', null], ['Still moving', $stats['open'], 'border-gold-500', 'open'], ['Overdue with an officer', $stats['overdue'], 'border-red-500', 'overdue'], ['Not yet filed', $stats['unfiled'], 'border-purple-500', 'unfiled']] as [$label, $value, $border, $state])
            <div class="card border-l-4 {{ $border }} p-4">
                <p class="text-2xl font-bold text-gray-900">@if($state)<a href="{{ route('incoming.index', ['state' => $state]) }}" class="hover:underline">{{ number_format($value) }}</a>@else{{ number_format($value) }}@endif</p>
                <p class="text-sm text-gray-600">{{ $label }}</p>
            </div>
        @endforeach
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">@if($officeName)<span class="font-medium text-gray-800">{{ $officeName }}.</span> @endif Each letter is scanned once when it arrives, then moves only in the e-Office. {{ number_format($letters->total()) }} {{ Str::plural('letter', $letters->total()) }} match.</p>
        <div class="flex gap-2">
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Export CSV</a>
            @if($canLog)<a href="{{ route('incoming.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Log a letter</a>@endif
        </div>
    </div>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-7">
        <div class="col-span-2">
            <label for="q" class="form-label">Search</label>
            <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Registry no., sender, their ref., subject">
        </div>
        <div>
            <label for="state" class="form-label">Status</label>
            <select id="state" name="state" class="form-input">
                <option value="">All</option>
                @foreach(['open' => 'Still moving', 'overdue' => 'Overdue', 'unfiled' => 'Not yet filed', 'closed' => 'Closed'] as $v => $l)<option value="{{ $v }}" @selected(($filters['state'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="via" class="form-label">Received by</label>
            <select id="via" name="via" class="form-input">
                <option value="">Any</option>
                @foreach($methods as $v => $l)<option value="{{ $v }}" @selected(($filters['via'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="directorate" class="form-label">Department</label>
            <select id="directorate" name="directorate" class="form-input">
                <option value="">All</option>
                <option value="none" @selected(($filters['directorate'] ?? '') === 'none')>Office of the EC</option>
                @foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }}</option>@endforeach
            </select>
        </div>
        <div><label for="from" class="form-label">Received from</label><input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="form-input"></div>
        <div><label for="to" class="form-label">to</label><input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="form-input"></div>
        <div class="col-span-2 flex items-end gap-2 lg:col-span-7">
            <button class="btn-primary">Filter</button>
            <a href="{{ route('incoming.index') }}" class="btn-secondary">Clear</a>
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Registry no. / received</th><th>From</th><th>Subject</th><th class="hidden lg:table-cell">Addressed to</th><th>Where it is now</th></tr></thead>
            <tbody>
            @forelse($letters as $d)
                <tr>
                    <td class="whitespace-nowrap">
                        @can('view', $d)
                            <a href="{{ route('documents.show', $d) }}" class="font-mono text-xs font-semibold text-brand-800 hover:underline">{{ $d->reference }}</a>
                        @else
                            <span class="font-mono text-xs font-semibold text-gray-700" title="Only those it was sent to can open it">{{ $d->reference }}</span>
                        @endif
                        <div class="text-xs text-gray-500">{{ $d->received_at?->format('j M Y, H:i') }}@if($d->received_via) · {{ Str::before($d->received_via->label(), ' ') }}@endif</div>
                    </td>
                    <td>
                        <span class="font-medium">{{ $d->external_party }}</span>
                        @if($d->external_reference)<div class="text-xs text-gray-500">Ref. {{ $d->external_reference }}@if($d->external_date) · {{ $d->external_date->format('j M Y') }}@endif</div>@endif
                    </td>
                    <td>
                        @if($showSubject($d)){{ $d->subject }}@else<span class="italic text-gray-500">Confidential</span>@endif
                        <div class="mt-0.5 flex flex-wrap gap-1">
                            @if($d->is_confidential)<span class="badge bg-gray-900 text-white">Confidential</span>@endif
                            @if($d->urgency->value !== 'normal')<span class="badge bg-red-100 text-red-800">{{ $d->urgency->label() }}</span>@endif
                        </div>
                    </td>
                    <td class="hidden text-sm lg:table-cell">{{ $d->addressedTo?->name }}<div class="text-xs text-gray-500">{{ $d->directorate?->abbreviation ?? 'Office of the EC' }}</div></td>
                    <td class="text-sm">
                        @if($d->isOpen() && $d->holder)
                            {{ $d->holder->name }}
                            <div @class(['text-xs', 'font-semibold text-red-700' => $d->isOverdue($sla), 'text-gray-500' => ! $d->isOverdue($sla)])>{{ $d->daysPending() }} working day(s)@if($d->isOverdue($sla)) · overdue @endif</div>
                        @else
                            <span class="badge {{ $d->status->badgeClasses() }}">{{ $d->status->label() }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-8 text-center text-gray-500">No letters match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $letters->links() }}</div>
</x-app-layout>
