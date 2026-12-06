@php
    $n = fn ($a) => '₦'.number_format((float) $a, 2);
    $pc = fn ($a, $b) => $b > 0 ? number_format($a / $b * 100, 1).'%' : '—';
@endphp
<x-app-layout title="Budget">
    <x-slot name="header">Budget {{ $year }}</x-slot>
    @include('finance.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-5">
        <div><label for="year" class="form-label">Year</label>
            <select id="year" name="year" class="form-input">@foreach(range(now()->year + 1, now()->year - 5) as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach</select></div>
        <div class="col-span-2 lg:col-span-1"><label for="department" class="form-label">Department</label>
            <select id="department" name="department" class="form-input"><option value="">All</option><option value="agency" @selected(($filters['department'] ?? '') === 'agency')>Agency-wide lines</option>
                @foreach($departments as $d)<option value="{{ $d->id }}" @selected(($filters['department'] ?? '') === (string) $d->id)>{{ $d->name }}</option>@endforeach</select></div>
        <div><label for="category" class="form-label">Category</label>
            <select id="category" name="category" class="form-input"><option value="">All</option>@foreach($categories as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($canEdit)<a href="{{ route('finance.budget.import') }}" class="btn-secondary"><x-icon name="upload" class="h-4 w-4" /> Import from Excel</a>@endif
        </div>
    </form>

    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-5">
        @foreach([['Appropriation', $totals['allocation']], ['Revised budget', $totals['revised']], ['Committed', $totals['committed']], ['Paid', $totals['paid']], ['Available', $totals['available']]] as [$label, $value])
            <div class="card min-w-0 break-words p-4"><div class="text-xs uppercase tracking-wide text-gray-500">{{ $label }}</div>
                <div @class(['mt-1 text-lg font-semibold', 'text-red-700' => $label === 'Available' && $value < 0])>{{ $n($value) }}</div>
                @if($label === 'Paid')<div class="text-xs text-gray-500">{{ $pc($totals['paid'], $totals['revised']) }} of the revised budget</div>@endif</div>
        @endforeach
    </div>

    <section class="card mb-6">
        <div class="card-header"><h3 class="font-semibold">Budget lines</h3><span class="text-sm text-gray-500">{{ $lines->count() }} line(s)</span></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Line</th><th>Department</th><th>Category</th><th class="text-right">Revised budget</th><th class="text-right">Committed</th><th class="text-right">Paid</th><th class="text-right">Available</th><th class="text-right">Used</th></tr></thead>
                <tbody>
                @forelse($lines as $l)
                    @php $f = $figures[$l->id]; @endphp
                    <tr @class(['text-gray-400' => ! $l->is_active])>
                        <td><a href="{{ route('finance.budget.show', [$l, 'year' => $year]) }}" class="text-brand-700 hover:underline"><span class="font-mono text-xs">{{ $l->code }}</span> {{ $l->name }}</a>@unless($l->is_active)<span class="ml-1 text-xs">(inactive)</span>@endunless</td>
                        <td>{{ $l->directorate?->abbreviation ?? 'Agency-wide' }}</td>
                        <td>{{ $l->category->label() }}</td>
                        <td class="text-right">{{ $n($f['revised']) }}</td>
                        <td class="text-right">{{ $n($f['committed']) }}</td>
                        <td class="text-right">{{ $n($f['paid']) }}</td>
                        <td @class(['text-right font-medium', 'text-red-700' => $f['available'] < 0])>{{ $n($f['available']) }}</td>
                        <td class="text-right">{{ $pc($f['paid'] + $f['committed'], $f['revised']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-6 text-center text-gray-500">No budget lines yet.@if($canEdit) Add one below or import the budget from Excel.@endif</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($canEdit)
        <section class="card">
            <div class="card-header"><h3 class="font-semibold">Add a budget line</h3></div>
            <form method="POST" action="{{ route('finance.budget.lines.store') }}" class="card-body grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                @csrf
                <div><label for="code" class="form-label">Economic code</label><input id="code" name="code" value="{{ old('code') }}" required maxlength="30" class="form-input font-mono">@error('code')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div class="lg:col-span-2"><label for="name" class="form-label">Name</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="150" class="form-input">@error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="new_category" class="form-label">Category</label><select id="new_category" name="category" class="form-input">@foreach($categories as $v => $l)<option value="{{ $v }}" @selected(old('category') === $v)>{{ $l }}</option>@endforeach</select></div>
                <div class="lg:col-span-2"><label for="directorate_id" class="form-label">Department</label>
                    <select id="directorate_id" name="directorate_id" class="form-input"><option value="">Agency-wide</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected((string) old('directorate_id') === (string) $d->id)>{{ $d->name }}</option>@endforeach</select></div>
                <div><label for="amount" class="form-label">Budget for {{ $year }} (₦)</label><input id="amount" name="amount" type="number" step="0.01" min="0" value="{{ old('amount') }}" class="form-input">@error('amount')<p class="form-error">{{ $message }}</p>@enderror</div>
                <input type="hidden" name="year" value="{{ $year }}">
                <div class="flex items-end"><button class="btn-primary">Add line</button></div>
            </form>
        </section>
    @endif
</x-app-layout>
