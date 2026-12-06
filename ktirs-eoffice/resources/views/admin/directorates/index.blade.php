<x-app-layout title="Departments">
    <x-slot name="header">Departments</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">Each department is headed by a Director and keeps its own register. Its code is used in reference numbers,
            e.g. KTIRS/<strong>PITD</strong>/MEMO/{{ now()->year }}/0001.</p>
        <a href="{{ route('admin.directorates.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New department</a>
    </div>

    @forelse($directorates as $group => $departments)
        <div class="card mb-4 overflow-x-auto">
            <div class="card-header"><h3 class="font-semibold">{{ $group }}</h3>
                @if($ed = $departments->first()->supervisingEd)<span class="text-sm text-gray-500">ED: {{ $ed->name }}</span>@endif</div>
            <table class="table">
                <thead><tr><th>Department</th><th>Code</th><th class="hidden md:table-cell">Director (head)</th><th class="text-right">Units</th><th class="text-right">Staff</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @foreach($departments as $d)
                    <tr>
                        <td class="font-medium">{{ $d->name }}</td>
                        <td><span class="font-mono">{{ $d->abbreviation }}</span></td>
                        <td class="hidden md:table-cell">{{ $d->head?->name ?? '—' }}</td>
                        <td class="text-right"><a href="{{ route('admin.departments.index', ['directorate' => $d->id]) }}" class="text-brand-700 hover:underline">{{ $d->departments_count }}</a></td>
                        <td class="text-right">{{ $d->users_count }}</td>
                        <td><x-status-badge :active="$d->is_active" /></td>
                        <td class="text-right"><a href="{{ route('admin.directorates.edit', $d) }}" class="text-brand-700 hover:underline">Edit</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <div class="card card-body text-center text-gray-500">No departments yet.</div>
    @endforelse
</x-app-layout>
