<x-app-layout title="Media coverage">
    <x-slot name="header">Media coverage</x-slot>
    @include('pr.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-8">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Headline or outlet" class="form-input"></div>
        <div><label for="tone" class="form-label">Tone</label><select id="tone" name="tone" class="form-input"><option value="">Any</option>@foreach($tones as $v => $l)<option value="{{ $v }}" @selected(($filters['tone'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="medium" class="form-label">Medium</label><select id="medium" name="medium" class="form-input"><option value="">Any</option>@foreach($media as $v => $l)<option value="{{ $v }}" @selected(($filters['medium'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="response" class="form-label">Response</label><select id="response" name="response" class="form-input"><option value="">Any</option><option value="needed" @selected(($filters['response'] ?? '') === 'needed')>Needed</option><option value="done" @selected(($filters['response'] ?? '') === 'done')>Made</option></select></div>
        <div><label for="from" class="form-label">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="form-input"></div>
        <div><label for="to" class="form-label">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="form-input"></div>
        <div class="flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
        </div>
        @if($officer)<div class="col-span-2 lg:col-span-8"><a href="{{ route('pr.coverage.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Record a story</a></div>@endif
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Published</th><th>Outlet</th><th>Headline</th><th>Tone</th><th>Linked to</th><th>Response</th></tr></thead>
            <tbody>
            @forelse($stories as $s)
                <tr>
                    <td class="whitespace-nowrap">{{ $s->published_on->format('j M Y') }}</td>
                    <td class="min-w-32">{{ $s->outlet }}<div class="text-xs text-gray-500">{{ $s->medium->label() }}</div></td>
                    <td class="min-w-64"><a href="{{ route('pr.coverage.show', $s) }}" class="text-brand-700 hover:underline">{{ $s->headline }}</a></td>
                    <td><span class="badge {{ $s->tone->badgeClasses() }}">{{ $s->tone->label() }}</span></td>
                    <td class="text-xs">{{ $s->pressRelease?->number ?? $s->campaign?->number ?? '—' }}</td>
                    <td>@if($s->response_status === 'needed')<span class="badge bg-red-100 text-red-800">Needed</span>@elseif($s->response_status === 'done')<span class="badge bg-brand-100 text-brand-800">Made</span>@else — @endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No stories here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $stories->links() }}</div>
    </section>
</x-app-layout>
