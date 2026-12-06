@php use App\Models\Posting; @endphp
<x-app-layout title="Postings">
    <x-slot name="header">Postings and redeployments</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">{{ number_format($postings->total()) }} {{ Str::plural('posting', $postings->total()) }}. Record a new posting from the officer's record (Career & postings).</p>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Export CSV</a>
    </div>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-6">
        <div class="col-span-2">
            <label for="q" class="form-label">Search</label>
            <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Name, file number, letter ref.">
        </div>
        <div>
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input">
                <option value="">All</option>
                @foreach(['scheduled' => 'Waiting to take effect', 'applied' => 'Took effect', 'cancelled' => 'Cancelled'] as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="directorate" class="form-label">Directorate (from or to)</label>
            <select id="directorate" name="directorate" class="form-input">
                <option value="">All</option>
                @foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }}</option>@endforeach
            </select>
        </div>
        <div><label for="from" class="form-label">Effective from</label><input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="form-input"></div>
        <div><label for="to" class="form-label">to</label><input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="form-input"></div>
        <div class="col-span-2 flex items-end gap-2 lg:col-span-6">
            <button class="btn-primary">Filter</button>
            <a href="{{ route('hr.postings.index') }}" class="btn-secondary">Clear</a>
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Effective</th><th>Officer</th><th>From → To</th><th class="hidden lg:table-cell">Handover</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($postings as $p)
                <tr>
                    <td class="whitespace-nowrap">{{ $p->effective_date->format('j M Y') }}@if($p->reference)<div class="text-xs text-gray-500">{{ $p->reference }}</div>@endif</td>
                    <td>@if($p->staff)<a href="{{ route('hr.staff.show', $p->staff) }}#history" class="font-medium text-brand-800 hover:underline">{{ $p->staff->formalName() }}</a><div class="text-xs text-gray-500">{{ $p->staff->file_number }}</div>@endif</td>
                    <td>
                        {{ Posting::unitLabel($p->fromDirectorate, $p->fromDepartment) }} <span class="text-gray-400">→</span> <strong>{{ Posting::unitLabel($p->toDirectorate, $p->toDepartment) }}</strong>
                        @if($p->new_designation || $p->head_of)<div class="text-xs text-gray-500">{{ collect([$p->new_designation, $p->head_of ? 'Head of '.$p->head_of : null])->filter()->join(' · ') }}</div>@endif
                    </td>
                    <td class="hidden text-xs lg:table-cell">{{ $p->handoverTo?->name ?? '—' }}@if($p->status === 'applied')<div class="text-gray-500">{{ $p->items_handed_over }} item(s) moved</div>@endif</td>
                    <td>
                        <span @class(['badge', 'bg-violet-100 text-violet-800' => $p->status === 'scheduled', 'bg-brand-100 text-brand-800' => $p->status === 'applied', 'bg-gray-100 text-gray-600' => $p->status === 'cancelled'])>
                            {{ ['scheduled' => 'Waiting', 'applied' => 'Took effect', 'cancelled' => 'Cancelled'][$p->status] }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">No postings match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $postings->links() }}</div>
</x-app-layout>
