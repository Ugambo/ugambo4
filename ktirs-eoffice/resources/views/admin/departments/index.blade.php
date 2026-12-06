<x-app-layout title="Departments & Units">
    <x-slot name="header">Departments & Units</x-slot>

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" class="flex items-end gap-2">
            <div>
                <label for="directorate" class="form-label">Directorate</label>
                <select id="directorate" name="directorate" class="form-input" onchange="this.form.submit()">
                    <option value="">All directorates</option>
                    @foreach($directorates as $d)<option value="{{ $d->id }}" @selected($directorateId == $d->id)>{{ $d->name }}</option>@endforeach
                </select>
            </div>
            <noscript><button class="btn-secondary">Filter</button></noscript>
        </form>
        <a href="{{ route('admin.departments.create', ['directorate' => $directorateId]) }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New department/unit</a>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Name</th><th>Type</th><th>Directorate</th><th class="hidden md:table-cell">Head</th><th class="text-right">Staff</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($departments as $dp)
                <tr>
                    <td class="font-medium">{{ $dp->name }} @if($dp->abbreviation)<span class="text-gray-400">({{ $dp->abbreviation }})</span>@endif</td>
                    <td>{{ \App\Models\Department::TYPES[$dp->type] ?? $dp->type }}</td>
                    <td>{{ $dp->directorate->abbreviation }}</td>
                    <td class="hidden md:table-cell">{{ $dp->head?->name ?? '—' }}</td>
                    <td class="text-right">{{ $dp->users_count }}</td>
                    <td><x-status-badge :active="$dp->is_active" /></td>
                    <td class="text-right"><a href="{{ route('admin.departments.edit', $dp) }}" class="text-brand-700 hover:underline">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No departments yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-app-layout>
