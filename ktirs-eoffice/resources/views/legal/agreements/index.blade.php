<x-app-layout title="Agreements">
    <x-slot name="header">Agreements register</x-slot>
    @include('legal.partials.nav')

    @if($toRenew && $filters['status'] !== 'renew')
        <div class="mb-4 rounded-md border border-gold-200 bg-gold-50 px-4 py-3 text-sm text-gold-900">
            {{ $toRenew }} agreement(s) end within {{ \App\Models\LegalAgreement::noticeDays() }} days or have ended. <a href="{{ route('legal.agreements.index', ['status' => 'renew']) }}" class="font-medium underline">Show them</a>
        </div>
    @endif

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, title or the other party" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                @foreach(['active' => 'In force', 'renew' => 'Ending soon or ended', 'terminated' => 'Terminated', 'all' => 'All'] as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="kind" class="form-label">Kind</label>
            <select id="kind" name="kind" class="form-input"><option value="">Any</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        @if($directorates->isNotEmpty())
            <div><label for="directorate_id" class="form-label">Department</label>
                <select id="directorate_id" name="directorate_id" class="form-input"><option value="">Any</option>@foreach($directorates as $d)<option value="{{ $d->id }}" @selected((int) ($filters['directorate_id'] ?? 0) === $d->id)>{{ $d->name }}</option>@endforeach</select></div>
        @endif
        <div class="flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($officer)<a href="{{ route('legal.agreements.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Register</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Agreement</th><th>Title</th><th>With</th><th>Department</th><th class="text-right">Value (₦)</th><th>Ends</th></tr></thead>
            <tbody>
            @forelse($agreements as $a)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('legal.agreements.show', $a) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $a->number }}</a></td>
                    <td class="min-w-48">{{ $a->title }}<div class="text-xs text-gray-500">{{ $a->kind->label() }}</div></td>
                    <td class="min-w-40">{{ $a->counterparty }}</td>
                    <td class="text-sm">{{ $a->directorate?->name ?? '—' }}</td>
                    <td class="text-right tabular-nums">{{ $a->value !== null ? number_format((float) $a->value, 2) : '—' }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $a->stateClasses() }}">{{ $a->stateLabel() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No agreements here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $agreements->links() }}</div>
    </section>
</x-app-layout>
