<x-app-layout title="Committees">
    <x-slot name="header">Committees</x-slot>
    @include('meetings.partials.nav')

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-gray-600">Each committee has a chair, a secretary, its members and the file its minutes go into.</p>
        @if($canCreate)<a href="{{ route('meetings.committees.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Set up a committee</a>@endif
    </div>
    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Committee</th><th>Chair</th><th>Secretary</th><th class="text-right">Members</th><th>File for minutes</th><th class="text-right">Meetings</th><th></th></tr></thead>
            <tbody>
            @forelse($committees as $c)
                <tr @class(['text-gray-400' => ! $c->is_active])>
                    <td class="min-w-48"><a href="{{ route('meetings.index', ['committee' => $c->id, 'status' => 'all']) }}" class="font-medium text-brand-700 hover:underline">{{ $c->name }}</a>
                        <div class="font-mono text-xs text-gray-500">{{ $c->code }}@unless($c->is_active) · no longer meets @endunless</div>
                        @if($c->description)<div class="text-xs text-gray-500">{{ \Illuminate\Support\Str::limit($c->description, 120) }}</div>@endif</td>
                    <td>{{ $c->chair->name }}</td>
                    <td>{{ $c->secretary->name }}</td>
                    <td class="text-right">{{ $c->members_count }}</td>
                    <td class="font-mono text-xs">{{ $c->file?->file_number ?? '—' }}</td>
                    <td class="text-right">{{ $c->meetings_count }}</td>
                    <td class="whitespace-nowrap text-right">@if(\App\Support\MeetingAccess::canEditCommittee(auth()->user(), $c))<a href="{{ route('meetings.committees.edit', $c) }}" class="text-sm text-brand-700 hover:underline">Change</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">You are on no committee yet.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
</x-app-layout>
