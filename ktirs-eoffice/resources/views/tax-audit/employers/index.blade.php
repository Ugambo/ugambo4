@php
    use App\Models\EmployerReturn as ER;
    $n = fn ($a) => '₦'.number_format((float) $a, 2);
    $overdue = now()->gt($due);
@endphp
<x-app-layout title="Employers' annual returns">
    <x-slot name="header">Employers' annual returns, {{ $year }}</x-slot>
    @include('tax-audit.partials.nav')

    @if($errors->any())
        <div class="mb-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"><ul class="list-inside list-disc">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-5">
        <div class="card card-body"><p class="text-xs text-gray-500">Employers</p><p class="text-xl font-semibold">{{ number_format($summary['total']) }}</p></div>
        <div class="card card-body"><p class="text-xs text-gray-500">Returns received</p><p class="text-xl font-semibold">{{ number_format($summary['received']) }}</p></div>
        <div class="card card-body"><p class="text-xs text-gray-500">Of which late</p><p class="text-xl font-semibold">{{ number_format($summary['late']) }}</p></div>
        <div class="card card-body"><p class="text-xs text-gray-500">{{ $overdue ? 'Outstanding' : 'Not yet received' }}</p><p @class(['text-xl font-semibold', 'text-red-700' => $overdue && $summary['pending'] > 0])>{{ number_format($summary['pending']) }}</p></div>
        <div class="card card-body col-span-2 sm:col-span-1"><p class="text-xs text-gray-500">PAYE declared</p><p class="text-xl font-semibold">{{ $n($summary['paye']) }}</p></div>
    </div>
    <p class="mb-4 text-sm text-gray-600">Returns for {{ $year }} are due by <strong>{{ $due->format('j F Y') }}</strong>.</p>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" value="{{ $year }}" class="form-input"></div>
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Employer or TIN" class="form-input"></div>
        <div><label for="state" class="form-label">Return</label>
            <select id="state" name="state" class="form-input"><option value="">All</option>
                @foreach(['received' => 'Received on time', 'late' => 'Received late', 'pending' => 'Not received'] as $v => $l)<option value="{{ $v }}" @selected(($filters['state'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="office" class="form-label">Office</label>
            <select id="office" name="office" class="form-input"><option value="">All</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) ($filters['office'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div class="flex items-end"><button class="btn-secondary">Show</button></div>
    </form>

    @if($canEdit)
        <div class="mb-4 flex flex-wrap items-start gap-2">
            <details class="card card-body text-sm"><summary class="cursor-pointer font-medium text-brand-700">Add an employer</summary>
                <form method="POST" action="{{ route('tax-audit.employers.store') }}" class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">@csrf
                    <input type="hidden" name="year" value="{{ $year }}">
                    <div class="sm:col-span-2"><label for="a_name" class="form-label">Employer</label><input id="a_name" name="employer_name" required maxlength="200" value="{{ old('employer_name') }}" class="form-input"></div>
                    <div><label for="a_tin" class="form-label">TIN</label><input id="a_tin" name="tin" maxlength="30" class="form-input"></div>
                    <div><label for="a_office" class="form-label">Tax office</label><select id="a_office" name="revenue_centre_id" class="form-input"><option value="">—</option>@foreach($offices as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select></div>
                    <div class="sm:col-span-2"><label for="a_address" class="form-label">Address</label><input id="a_address" name="address" maxlength="255" class="form-input"></div>
                    <div><button class="btn-secondary btn-sm">Add</button></div>
                </form>
            </details>
            <a href="{{ route('tax-audit.employers.import', ['year' => $year]) }}" class="btn-secondary"><x-icon name="upload" class="h-4 w-4" /> Import from Excel</a>
            @if($previousCount > 0)
                <form method="POST" action="{{ route('tax-audit.employers.copy') }}">@csrf<input type="hidden" name="year" value="{{ $year }}"><button class="btn-secondary">Copy the {{ $previousCount }} employer(s) from {{ $year - 1 }}</button></form>
            @endif
            @if($overdue && $summary['pending'] > 0)
                <form id="remind-form" method="POST" action="{{ route('tax-audit.employers.remind') }}" class="ml-auto">@csrf<input type="hidden" name="year" value="{{ $year }}">
                    <button class="btn-primary">Print reminders</button><p class="mt-1 text-xs text-gray-500">To the employers ticked, or to all outstanding if none are.</p></form>
            @endif
        </div>
    @endif

    <section class="card">
        <div class="overflow-x-auto"><table class="table text-sm">
            <thead><tr>@if($canEdit && $overdue)<th class="w-8"><span class="sr-only">Choose</span></th>@endif<th>Employer</th><th>Return</th><th class="text-right">Staff</th><th class="text-right">Emoluments</th><th class="text-right">PAYE deducted</th><th>Reminded</th>@if($canEdit)<th></th>@endif</tr></thead>
            <tbody>
            @forelse($rows as $r)
                @php $state = $r->state(); @endphp
                <tr>
                    @if($canEdit && $overdue)<td>@unless($r->received_on)<input type="checkbox" name="ids[]" value="{{ $r->id }}" form="remind-form" aria-label="Remind {{ $r->employer_name }}" class="rounded border-gray-300">@endunless</td>@endif
                    <td>{{ $r->employer_name }}<div class="text-xs text-gray-500">{{ $r->tin ? 'TIN '.$r->tin : 'No TIN' }}@if($r->office) · {{ $r->office->name }}@endif</div></td>
                    <td class="whitespace-nowrap"><span class="badge {{ ER::stateClasses($state) }}">{{ ER::stateLabel($state) }}</span>@if($r->received_on)<div class="text-xs text-gray-500">{{ $r->received_on->format('j M Y') }}</div>@endif</td>
                    <td class="text-right">{{ $r->staff_count !== null ? number_format($r->staff_count) : '—' }}</td>
                    <td class="text-right">{{ $r->total_emoluments !== null ? $n($r->total_emoluments) : '—' }}</td>
                    <td class="text-right">{{ $r->paye_deducted !== null ? $n($r->paye_deducted) : '—' }}</td>
                    <td class="whitespace-nowrap">{{ $r->reminded_on ? $r->reminded_on->format('j M Y').($r->reminders > 1 ? ' ('.$r->reminders.')' : '') : '—' }}</td>
                    @if($canEdit)
                        <td class="text-right">
                            <details class="text-left"><summary class="cursor-pointer whitespace-nowrap text-xs text-brand-700">{{ $r->received_on ? 'Edit' : 'Record return' }}</summary>
                                <form method="POST" action="{{ route('tax-audit.employers.update', $r) }}" class="mt-2 grid w-64 grid-cols-2 gap-2">@csrf @method('PUT')
                                    <div class="col-span-2"><label for="rc{{ $r->id }}" class="form-label">Received on</label><input id="rc{{ $r->id }}" name="received_on" type="date" max="{{ today()->toDateString() }}" value="{{ $r->received_on?->toDateString() ?? today()->toDateString() }}" class="form-input py-1"></div>
                                    <div><label for="sc{{ $r->id }}" class="form-label">Staff</label><input id="sc{{ $r->id }}" name="staff_count" type="number" min="0" value="{{ $r->staff_count }}" class="form-input py-1"></div>
                                    <div><label for="pd{{ $r->id }}" class="form-label">PAYE (₦)</label><input id="pd{{ $r->id }}" name="paye_deducted" type="number" step="0.01" min="0" value="{{ $r->paye_deducted }}" class="form-input py-1"></div>
                                    <div class="col-span-2"><label for="te{{ $r->id }}" class="form-label">Total emoluments (₦)</label><input id="te{{ $r->id }}" name="total_emoluments" type="number" step="0.01" min="0" value="{{ $r->total_emoluments }}" class="form-input py-1"></div>
                                    <div class="col-span-2"><label for="nt{{ $r->id }}" class="form-label">Note</label><input id="nt{{ $r->id }}" name="note" maxlength="250" value="{{ $r->note }}" class="form-input py-1"></div>
                                    <div class="col-span-2"><button class="btn-secondary btn-sm">Save</button></div>
                                </form>
                            </details>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="8" class="py-6 text-center text-gray-500">No employers on the {{ $year }} list yet.@if($canEdit && $previousCount) Copy last year's list to start.@endif</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $rows->links() }}</div>
    </section>
</x-app-layout>
