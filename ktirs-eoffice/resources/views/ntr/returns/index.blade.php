<x-app-layout title="Returns from MDAs">
    <x-slot name="header">Returns from MDAs</x-slot>
    @include('ntr.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All</option></select></div>
        <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" value="{{ $filters['year'] }}" class="form-input"></div>
        <div class="col-span-2"><label for="mda" class="form-label">MDA</label>
            <select id="mda" name="mda" class="form-input"><option value="">All MDAs</option>@foreach($mdas as $id => $name)<option value="{{ $id }}" @selected((int) ($filters['mda'] ?? 0) === $id)>{{ $name }}</option>@endforeach</select></div>
        <div class="flex items-end"><button class="btn-secondary">Show</button></div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>MDA</th><th>Period</th><th>Received</th><th class="text-right">Collected (₦)</th><th class="text-right">Paid in (₦)</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($returns as $r)
                <tr>
                    <td class="min-w-48"><a href="{{ route('ntr.mdas.show', $r->mda) }}" class="text-brand-700 hover:underline">{{ $r->mda->name }}</a></td>
                    <td class="whitespace-nowrap">{{ $r->periodLabel() }}</td>
                    <td class="whitespace-nowrap text-sm">{{ $r->received_on->format('j M Y') }}{!! $r->wasLate() ? ' <span class="text-xs text-red-700">late</span>' : '' !!}<div class="text-xs text-gray-500">{{ $r->recorder?->name }}</div></td>
                    <td class="text-right tabular-nums">{{ number_format((float) $r->collected, 2) }}</td>
                    <td class="text-right tabular-nums">{{ number_format((float) $r->remitted, 2) }}</td>
                    <td><span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span></td>
                    <td class="whitespace-nowrap">
                        @if($r->status->value === 'received' && \App\Support\NtrAccess::canAccept($user, $r))
                            <form method="POST" action="{{ route('ntr.returns.accept', $r) }}">@csrf<button class="btn-primary btn-sm">Accept</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No returns here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $returns->links() }}</div>
    </section>
    <p class="mt-3 text-xs text-gray-500">Record a return, or query one, from the MDA's page.</p>
</x-app-layout>
