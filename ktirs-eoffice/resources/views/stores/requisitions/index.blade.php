<x-app-layout title="Store requisitions">
    <x-slot name="header">Store requisitions</x-slot>
    @include('stores.partials.nav')

    <p class="mb-4 text-sm text-gray-600">Requisitions come here once they are finally approved. The store issues against them, in one go or in parts, or closes what cannot be supplied with a reason. {{ number_format($requisitions->total()) }} match.</p>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Reference or subject"></div>
        <div>
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input">@foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach</select>
        </div>
        <div>
            <label for="store" class="form-label">Store</label>
            <select id="store" name="store" class="form-input"><option value="">All</option>@foreach($stores as $v => $l)<option value="{{ $v }}" @selected((string) ($filters['store'] ?? '') === (string) $v)>{{ $l }}</option>@endforeach</select>
        </div>
        <div>
            <label for="directorate" class="form-label">From</label>
            <select id="directorate" name="directorate" class="form-input"><option value="">All</option>@foreach($directorates as $v => $l)<option value="{{ $v }}" @selected((string) ($filters['directorate'] ?? '') === (string) $v)>{{ $l }}</option>@endforeach</select>
        </div>
        <div class="flex items-end gap-2"><button class="btn-primary">Filter</button></div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Requisition</th><th>Subject</th><th>Requested by</th><th>Store</th><th class="text-right">Lines</th><th>Approved</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($requisitions as $d)
                <tr>
                    <td class="whitespace-nowrap font-mono text-xs"><a href="{{ route('documents.show', $d) }}" class="text-brand-700 hover:underline">{{ $d->reference }}</a></td>
                    <td class="max-w-xs truncate">{{ $d->subject }}@if(! empty($d->meta['needed_by']))<span class="block text-xs text-gray-500">Needed by {{ \Illuminate\Support\Carbon::parse($d->meta['needed_by'])->format('j M Y') }}</span>@endif</td>
                    <td>{{ $d->creator?->name }}<span class="block text-xs text-gray-500">{{ $d->directorate?->abbreviation ?? 'EC office' }}</span></td>
                    <td>{{ $d->store?->code ?? ($d->meta['store'] ?? '—') }}</td>
                    <td class="text-right">{{ $d->items->count() }}</td>
                    <td class="whitespace-nowrap">{{ $d->approved_at?->format('j M Y') }}</td>
                    <td><span class="badge {{ $d->store_status->badgeClasses() }}">{{ $d->store_status->label() }}</span></td>
                    <td class="text-right">@if($canManage && $d->store_status->isOpen())<a href="{{ route('stores.requisitions.issue', $d) }}" class="btn-primary btn-sm">Issue</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-6 text-center text-gray-500">No requisitions match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $requisitions->links() }}</div>
</x-app-layout>
