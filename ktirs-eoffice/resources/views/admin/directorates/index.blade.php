<x-app-layout title="Directorates">
    <x-slot name="header">Directorates</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">The abbreviation is used in reference numbers, e.g. KTIRS/<strong>ABBR</strong>/MEMO/{{ now()->year }}/0001.</p>
        <a href="{{ route('admin.directorates.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New directorate</a>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Directorate</th><th>Abbr.</th><th class="hidden md:table-cell">Director (head)</th><th class="hidden md:table-cell">Reports to (ED)</th><th class="text-right">Depts</th><th class="text-right">Staff</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($directorates as $d)
                <tr>
                    <td class="font-medium">{{ $d->name }}</td>
                    <td><span class="font-mono">{{ $d->abbreviation }}</span></td>
                    <td class="hidden md:table-cell">{{ $d->head?->name ?? '—' }}</td>
                    <td class="hidden md:table-cell">{{ $d->supervisingEd?->name ?? '—' }}</td>
                    <td class="text-right"><a href="{{ route('admin.departments.index', ['directorate' => $d->id]) }}" class="text-brand-700 hover:underline">{{ $d->departments_count }}</a></td>
                    <td class="text-right">{{ $d->users_count }}</td>
                    <td><x-status-badge :active="$d->is_active" /></td>
                    <td class="text-right"><a href="{{ route('admin.directorates.edit', $d) }}" class="text-brand-700 hover:underline">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-6 text-center text-gray-500">No directorates yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-app-layout>
