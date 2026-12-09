<x-app-layout title="Travel requests">
    <x-slot name="header">Travel on duty</x-slot>
    @include('travel.partials.nav')

    @if($toDecide && $filters['status'] !== 'decide')
        <div class="mb-4 rounded-md border border-gold-200 bg-gold-50 px-4 py-3 text-sm text-gold-900">
            {{ $toDecide }} request(s) wait for you to recommend or approve. <a href="{{ route('travel.index', ['status' => 'decide']) }}" class="font-medium underline">Show them</a>
        </div>
    @endif

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Reference, destination, purpose or name" class="form-input"></div>
        <div class="col-span-2"><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                <option value="mine" @selected($filters['status'] === 'mine')>My travel</option>
                @if($toDecide || $filters['status'] === 'decide')<option value="decide" @selected($filters['status'] === 'decide')>Waiting for me to recommend or approve</option>@endif
                @if($finance || $seesAll)
                    <option value="advance" @selected($filters['status'] === 'advance')>Approved: advance to pay</option>
                    <option value="retiring" @selected($filters['status'] === 'retiring')>Retirements to check</option>
                @endif
                @if($finance || $seesAll || $directorates)
                    <option value="toretire" @selected($filters['status'] === 'toretire')>Back, not yet retired</option>
                    <option value="overdue" @selected($filters['status'] === 'overdue')>Retirement overdue</option>
                    <option value="live" @selected($filters['status'] === 'live')>Approved and not yet retired</option>
                @endif
                @foreach(\App\Enums\TravelStatus::cases() as $s)<option value="{{ $s->value }}" @selected($filters['status'] === $s->value)>{{ $s->label() }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            <a href="{{ route('travel.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Ask to travel</a>
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Reference</th><th>Officer</th><th>Destination and purpose</th><th>When</th><th class="text-right">Estimate</th><th>Where it stands</th></tr></thead>
            <tbody>
            @forelse($travel as $t)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('travel.show', $t) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $t->number }}</a></td>
                    <td class="min-w-40">{{ $t->traveller->name }}<div class="text-xs text-gray-500">{{ $t->directorate?->abbreviation }}</div></td>
                    <td class="min-w-48">{{ $t->destination }}<div class="text-xs text-gray-500">{{ \Illuminate\Support\Str::limit($t->purpose, 80) }}</div></td>
                    <td class="min-w-36 text-sm">{{ $t->period() }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ \App\Models\TravelRequest::naira($t->estimate) }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $t->stateClasses() }}">{{ $t->stateLabel() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No travel here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $travel->links() }}</div>
    </section>
</x-app-layout>
