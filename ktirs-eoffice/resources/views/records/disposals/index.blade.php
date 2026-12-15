<x-app-layout title="Disposals">
    <x-slot name="header">Disposals</x-slot>
    @include('records.nav')

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">Closed files are destroyed only when their retention period has run and the Executive Chairman has approved the list. The register entries and electronic folios stay.</p>
        @if($manages)<a href="{{ route('records.disposals.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New disposal list</a>@endif
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Reference</th><th>Files</th><th>Method</th><th>Proposed</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($disposals as $d)
                    <tr>
                        <td><a href="{{ route('records.disposals.show', $d) }}" class="font-medium text-brand-800 hover:underline">{{ $d->reference }}</a></td>
                        <td>{{ $d->files_count }}</td>
                        <td>{{ $d->method->label() }}</td>
                        <td class="text-sm">{{ $d->proposed_at->format('j M Y') }} <span class="block text-xs text-gray-500">{{ $d->proposer?->name }}</span></td>
                        <td><span class="badge {{ $d->status->badgeClasses() }}">{{ $d->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-sm text-gray-500">No disposal lists yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $disposals->links() }}
</x-app-layout>
