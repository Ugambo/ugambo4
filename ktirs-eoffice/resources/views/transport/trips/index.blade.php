<x-app-layout title="Vehicle requests">
    <x-slot name="header">{{ $officer ? 'Vehicle requests' : 'My vehicle requests' }}</x-slot>
    @include('transport.partials.nav')

    @if($toApprove && $filters['status'] !== 'approve')
        <div class="mb-4 rounded-md border border-gold-200 bg-gold-50 px-4 py-3 text-sm text-gold-900">
            {{ $toApprove }} request(s) wait for your approval. <a href="{{ route('transport.trips.index', ['status' => 'approve']) }}" class="font-medium underline">Show them</a>
        </div>
    @endif

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, destination, name or plate" class="form-input"></div>
        <div class="col-span-2 lg:col-span-1"><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="raised" @selected($filters['status'] === 'raised')>Asked by me</option>
                @if($toApprove || $filters['status'] === 'approve')<option value="approve" @selected($filters['status'] === 'approve')>Waiting for my approval</option>@endif
                @if($driver)<option value="driving" @selected($filters['status'] === 'driving')>Trips I drive</option>@endif
                @if($unit)<option value="unit" @selected($filters['status'] === 'unit')>My department's or unit's</option>@endif
                @if($officer)
                    <option value="waiting" @selected($filters['status'] === 'waiting')>Approved, to allocate</option>
                    <option value="out" @selected($filters['status'] === 'out')>Allocated or out</option>
                    <option value="overdue" @selected($filters['status'] === 'overdue')>Should be back by now</option>
                    <option value="open" @selected($filters['status'] === 'open')>All open</option>
                @endif
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        <div><label for="date" class="form-label">Out on</label><input id="date" name="date" type="date" value="{{ $filters['date'] ?? '' }}" class="form-input"></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            <a href="{{ route('transport.trips.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Ask for a vehicle</a>
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Request</th><th>Who</th><th>Where to</th><th>When</th><th>Vehicle and driver</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($trips as $t)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('transport.trips.show', $t) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $t->number }}</a></td>
                    <td class="min-w-40">{{ $t->requester->name }}<div class="text-xs text-gray-500">{{ $t->unitName() }}</div></td>
                    <td class="min-w-40">{{ $t->destination }}<div class="text-xs text-gray-500">{{ $t->passengers }} passenger{{ $t->passengers === 1 ? '' : 's' }}</div></td>
                    <td class="min-w-44 text-sm">{{ $t->period() }}</td>
                    <td class="text-sm">@if($t->vehicle){{ $t->vehicle->plate_number }}<div class="text-xs text-gray-500">{{ $t->driver?->name }}</div>@else — @endif</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $t->status->badgeClasses() }}">{{ $t->status->label() }}</span>
                        @if($t->isOverdueReturn())<div class="mt-1 text-xs font-medium text-red-700">Should be back</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No requests here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $trips->links() }}</div>
    </section>
</x-app-layout>
