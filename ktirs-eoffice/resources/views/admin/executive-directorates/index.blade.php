<x-app-layout title="Directorates">
    <x-slot name="header">Directorates</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">Each Directorate is led by an Executive Director. Its departments, each headed by a Director, report to that ED.
            See the whole <a href="{{ route('organisation') }}" class="text-brand-700 hover:underline">organisation chart</a>.</p>
        <a href="{{ route('admin.executive-directorates.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New directorate</a>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Directorate</th><th>Code</th><th>Executive Director</th><th class="hidden md:table-cell">Departments</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($directorates as $d)
                <tr>
                    <td class="font-medium">{{ $d->name }}</td>
                    <td><span class="font-mono">{{ $d->abbreviation }}</span></td>
                    <td>{{ $d->ed?->name ?? '—' }}</td>
                    <td class="hidden md:table-cell text-gray-600">{{ $d->departments->map(fn ($dp) => $dp->abbreviation)->join(', ') ?: '—' }}</td>
                    <td><x-status-badge :active="$d->is_active" /></td>
                    <td class="text-right"><a href="{{ route('admin.executive-directorates.edit', $d) }}" class="text-brand-700 hover:underline">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No directorates yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-app-layout>
