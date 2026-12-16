<x-app-layout title="Landing page: leadership">
    <x-slot name="header">Landing page: leadership</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">The Governor, the Executive Chairman and the Executive Directors shown on the public
            <a href="{{ route('home') }}" target="_blank" class="text-brand-700 hover:underline">landing page</a>. Only those marked published are shown.
            There is one Executive Director for each active directorate under Admin → Directorates.</p>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Photo</th><th>Position</th><th>Name</th><th>Shown</th><th class="hidden md:table-cell">Last changed</th><th></th></tr></thead>
            <tbody>
            @foreach($slots as $p)
                <tr>
                    <td>
                        @if($p->photo_path)
                            <img src="{{ route('admin.leadership.photo', $p->slot) }}" alt="" class="h-12 w-10 rounded object-cover">
                        @else
                            <span class="flex h-12 w-10 items-center justify-center rounded bg-gray-100 text-gray-400"><x-icon name="user" class="h-5 w-5" /></span>
                        @endif
                    </td>
                    <td class="font-medium">{{ $p->displayTitle() }}</td>
                    <td>{{ $p->full_name ?: '—' }}</td>
                    <td>
                        @if(! $p->exists)
                            <span class="badge bg-gray-100 text-gray-600">Not entered</span>
                        @else
                            <x-status-badge :active="$p->is_published" on="Published" off="Hidden" />
                        @endif
                    </td>
                    <td class="hidden md:table-cell text-gray-600">{{ $p->exists ? $p->updated_at->format('j M Y').($p->editor ? ' · '.$p->editor->name : '') : '—' }}</td>
                    <td class="text-right"><a href="{{ route('admin.leadership.edit', $p->slot) }}" class="text-brand-700 hover:underline">{{ $p->exists ? 'Edit' : 'Enter' }}</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-app-layout>
