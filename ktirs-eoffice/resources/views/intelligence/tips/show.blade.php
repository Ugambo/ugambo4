<x-app-layout :title="$tip->number">
    <x-slot name="header">{{ $tip->subject }}</x-slot>
    @include('intelligence.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card p-5 text-sm lg:col-span-2">
            <p class="font-mono text-xs text-gray-500">{{ $tip->number }}</p>
            <p class="text-gray-600">Given by {{ $tip->reporter->name }} on {{ $tip->created_at->format('j M Y, H:i') }}@if($tip->hide_name) · <strong>name kept from the investigators</strong>@endif</p>
            @if($tip->about)<p class="mt-3"><span class="text-xs uppercase text-gray-500">Concerns</span><br>{{ $tip->about }}</p>@endif
            <p class="mt-3 whitespace-pre-line">{{ $tip->details }}</p>
            @if($tip->attachments->isNotEmpty())
                <ul class="mt-3 flex flex-wrap gap-2">@foreach($tip->attachments as $f)<li><a href="{{ route('intelligence.tips.paper', [$tip, $f]) }}" class="inline-flex items-center gap-1 rounded border border-gray-200 px-2 py-1 text-brand-700 hover:bg-gray-50"><x-icon name="document" class="h-4 w-4" /> {{ $f->original_name }}</a></li>@endforeach</ul>
            @endif
        </section>

        <aside class="space-y-4">
            <section class="card p-5 text-sm">
                <h2 class="font-semibold">Status</h2>
                @if($tip->status === 'received')
                    <p class="mt-2">Waiting for the head of Intelligence &amp; Investigation.</p>
                @elseif($handles)
                    <p class="mt-2">{{ $tip->statusLabel() }} by {{ $tip->handler?->name }} on {{ $tip->handled_at?->format('j M Y') }}.</p>
                    @if($tip->note)<p class="mt-1 text-gray-600">{{ $tip->note }}</p>@endif
                    @if($caseVisible)<a href="{{ route('intelligence.cases.show', $tip->intelCase) }}" class="mt-2 inline-block text-brand-700 hover:underline">Case {{ $tip->intelCase->number }}</a>@endif
                @else
                    <p class="mt-2">Dealt with on {{ $tip->handled_at?->format('j M Y') }}. Thank you.</p>
                @endif
            </section>
            @if($handles && $tip->status === 'received')
                <section class="card border-l-4 border-gold-400 p-5 text-sm">
                    <h2 class="font-semibold">Deal with it</h2>
                    <a href="{{ route('intelligence.cases.create', ['tip' => $tip->id]) }}" class="btn-primary btn-sm mt-3">Open a case from it</a>
                    <form method="POST" action="{{ route('intelligence.tips.file', $tip) }}" class="mt-4 space-y-2 border-t border-gray-100 pt-3">
                        @csrf
                        <label for="note" class="form-label">Or file it: why no case is needed</label>
                        <textarea id="note" name="note" rows="2" maxlength="500" required class="form-input"></textarea>
                        @error('note')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">File it</button>
                    </form>
                </section>
            @endif
        </aside>
    </div>
</x-app-layout>
