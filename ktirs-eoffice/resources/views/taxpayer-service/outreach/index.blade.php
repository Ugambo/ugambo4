@php use Illuminate\Support\Str; @endphp
<x-app-layout title="Outreach">
    <x-slot name="header">Taxpayer education and outreach</x-slot>
    @include('taxpayer-service.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" min="2000" max="2100" value="{{ $filters['year'] }}" class="form-input"></div>
        <div class="col-span-2 lg:col-span-2"><label for="kind" class="form-label">Kind</label>
            <select id="kind" name="kind" class="form-input"><option value="">Any</option>
                @foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-3">
            <button class="btn-secondary">Show</button>
            @if($canAdd)<a href="{{ route('taxpayer-service.outreach.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Record outreach</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Date</th><th>Activity</th><th>Place or medium · audience</th><th class="text-right">Reached</th><th>Office</th><th></th></tr></thead>
            <tbody>
            @forelse($events as $e)
                <tr>
                    <td class="whitespace-nowrap">{{ $e->held_on->format('j M Y') }}</td>
                    <td class="min-w-48">{{ $e->title }}<div class="text-xs text-gray-500">{{ $e->kind->label() }}</div>@if($e->notes)<div class="mt-1 text-xs text-gray-600">{{ Str::limit($e->notes, 140) }}</div>@endif</td>
                    <td>{{ $e->place }}@if($e->audience)<div class="text-xs text-gray-500">{{ $e->audience }}</div>@endif</td>
                    <td class="text-right tabular-nums">{{ $e->attendance !== null ? number_format($e->attendance) : '—' }}</td>
                    <td>{{ $e->officeName() }}<div class="text-xs text-gray-500">{{ $e->creator->name }}</div></td>
                    <td class="whitespace-nowrap text-right"><a href="{{ route('taxpayer-service.outreach.edit', $e) }}" class="text-sm text-brand-700 hover:underline">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No outreach recorded for {{ $filters['year'] }}.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $events->links() }}</div>
    </section>
</x-app-layout>
