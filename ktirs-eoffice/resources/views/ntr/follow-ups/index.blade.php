<x-app-layout title="Following up MDAs">
    <x-slot name="header">Following up MDAs</x-slot>
    @include('ntr.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div><label for="show" class="form-label">Show</label>
            <select id="show" name="show" class="form-input">
                @foreach(['pending' => 'Next steps waiting', 'due' => 'Due now', 'all' => 'Everything'] as $v => $l)<option value="{{ $v }}" @selected($filters['show'] === $v)>{{ $l }}</option>@endforeach
            </select></div>
        <div><label for="kind" class="form-label">How</label>
            <select id="kind" name="kind" class="form-input"><option value="">Any</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="flex items-end"><button class="btn-secondary">Show</button></div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Date</th><th>MDA</th><th>How</th><th>Subject</th><th>Next step by</th><th></th></tr></thead>
            <tbody>
            @forelse($list as $f)
                <tr>
                    <td class="whitespace-nowrap text-sm">{{ $f->happened_on->format('j M Y') }}<div class="text-xs text-gray-500">{{ $f->user?->name }}</div></td>
                    <td class="min-w-48"><a href="{{ route('ntr.mdas.show', $f->mda) }}" class="text-brand-700 hover:underline">{{ $f->mda->name }}</a><div class="text-xs text-gray-500">{{ $f->mda->deskOfficer?->name }}</div></td>
                    <td class="text-sm">{{ $f->kind->label() }}</td>
                    <td class="min-w-48 text-sm">{{ $f->number ? $f->number.': ' : '' }}{{ $f->subject }}</td>
                    <td class="whitespace-nowrap">
                        @if($f->done_at)<span class="badge bg-brand-100 text-brand-800">Done</span>
                        @elseif($f->follow_up_on)<span @class(['text-sm', 'font-medium text-red-700' => $f->isDue()])>{{ $f->follow_up_on->format('j M Y') }}</span>@endif
                    </td>
                    <td>@if($f->number)<a href="{{ route('ntr.follow-ups.pdf', $f) }}" class="text-sm text-brand-700 hover:underline">Letter</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">Nothing here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $list->links() }}</div>
    </section>
</x-app-layout>
