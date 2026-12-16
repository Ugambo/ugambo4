<x-app-layout :title="'Versions · '.$document->displayReference()">
    <x-slot name="header">Versions of {{ $document->displayReference() }}</x-slot>

    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        <a href="{{ route('documents.show', $document) }}" class="text-brand-700 hover:underline">← Back to the document</a>
        <span class="text-gray-500">· {{ $document->subject }}</span>
    </div>

    <section class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Version</th><th>What</th><th>By</th><th>When</th><th></th></tr></thead>
                <tbody>
                @forelse($versions as $v)
                    <tr>
                        <td class="font-mono">{{ $v->number }}@if($loop->first) <span class="badge bg-brand-50 text-brand-800">Latest</span>@endif</td>
                        <td>{{ $v->stageLabel() }}@if($v->note)<div class="text-xs text-gray-500">{{ $v->note }}</div>@endif</td>
                        <td>{{ $v->saver?->name }}</td>
                        <td class="whitespace-nowrap">{{ $v->updated_at->format('j M Y, H:i') }}</td>
                        <td class="text-right"><a href="{{ route('documents.versions.show', [$document, $v]) }}" class="btn-secondary btn-sm">{{ $loop->last ? 'Read' : 'See what changed' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-gray-500">No versions kept yet. Versions are kept from the first save.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @unless($canRestore)
        <p class="mt-3 text-xs text-gray-500">Drafts saved before the document went out are seen only by its author.</p>
    @endunless
</x-app-layout>
