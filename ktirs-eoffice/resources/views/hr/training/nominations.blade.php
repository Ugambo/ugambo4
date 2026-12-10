<x-app-layout title="Training nominations">
    <x-slot name="header">Training nominations</x-slot>
    @include('hr.training.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input" onchange="this.form.submit()">
                @if($manager || $heads)<option value="to_me" @selected($filters['status'] === 'to_me')>Waiting for me</option>@endif
                <option value="mine" @selected($filters['status'] === 'mine')>My own</option>
                <option value="open" @selected($filters['status'] === 'open')>All open</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        <div class="flex items-end"><button class="btn-secondary">Show</button></div>
    </form>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Officer</th><th>Programme</th><th>Dates</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($list as $n)
                    <tr>
                        <td class="min-w-44"><a href="{{ route('hr.training.nominations.show', $n) }}" class="text-brand-700 hover:underline">{{ $n->staff?->displayName() }}</a>
                            <div class="text-xs text-gray-500">{{ $n->staff?->directorate?->abbreviation ?? $n->staff?->directorate?->name }}</div></td>
                        <td class="min-w-48">{{ $n->programme->title }}</td>
                        <td class="whitespace-nowrap">{{ $n->programme->dates() }}</td>
                        <td class="min-w-32"><span class="badge whitespace-normal {{ $n->status->badgeClasses() }}">{{ $n->status->label() }}</span>
                            @if($n->isReportOverdue())<div class="text-xs font-medium text-red-700">Report overdue since {{ $n->report_due_on->format('j M') }}</div>
                            @elseif($n->status->value === 'attended' && $n->report_due_on)<div class="text-xs text-gray-500">Report by {{ $n->report_due_on->format('j M Y') }}</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-6 text-center text-gray-500">Nothing here.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="px-4 py-3">{{ $list->links() }}</div>
        </section>

        <section class="card min-w-0 self-start">
            <div class="card-header"><h2 class="font-semibold">My training record</h2></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse($record as $h)
                    <li class="px-4 py-2"><p class="font-medium">{{ $h->title }}</p><p class="text-xs text-gray-500">{{ $h->event_date?->format('j M Y') }}{{ $h->details ? ' · '.$h->details : '' }}</p></li>
                @empty
                    <li class="px-4 py-3 text-gray-500">No training on your HR record yet.</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-app-layout>
