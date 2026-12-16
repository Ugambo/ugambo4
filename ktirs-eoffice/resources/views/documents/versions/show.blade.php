@php
    $mark = function (array $diff) {
        return collect($diff)->map(fn ($piece) => match ($piece[0]) {
            'del' => '<del class="rounded bg-red-100 px-0.5 text-red-800">'.e($piece[1]).'</del>',
            'ins' => '<ins class="rounded bg-green-100 px-0.5 text-green-900 no-underline">'.e($piece[1]).'</ins>',
            default => e($piece[1]),
        })->join('');
    };
    [$out, $in] = $bodyDiff ? \App\Support\TextDiff::counts($bodyDiff) : [0, 0];
@endphp
<x-app-layout :title="'Version '.$version->number.' · '.$document->displayReference()">
    <x-slot name="header">Version {{ $version->number }} of {{ $document->displayReference() }}</x-slot>

    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        <a href="{{ route('documents.versions', $document) }}" class="text-brand-700 hover:underline">← All versions</a>
        <span class="badge bg-gray-100 text-gray-700">{{ $version->stageLabel() }}</span>
        <span class="text-gray-500">{{ $version->saver?->name }} · {{ $version->updated_at->format('j M Y, H:i') }}</span>
        @if($canRestore && $version->number !== $versions->max('number'))
            <form method="POST" action="{{ route('documents.versions.restore', [$document, $version]) }}" class="ml-auto" data-confirm="Put the draft back to version {{ $version->number }}? The current text stays in the history.">@csrf
                <button class="btn-secondary btn-sm">Put the draft back to this version</button>
            </form>
        @endif
    </div>

    @if($version->note)
        <div class="mb-4 rounded-md border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-900"><span class="font-semibold">Note:</span> {{ $version->note }}</div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            @if($old)
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold">What changed from version {{ $old->number }} to {{ $new->number }}</h2>
                        <span class="text-xs text-gray-500">{{ $out }} word(s) taken out · {{ $in }} added</span>
                    </div>
                    <div class="card-body space-y-4 text-sm">
                        <div><p class="text-gray-500">Subject</p><p class="font-semibold uppercase">{!! $mark($subjectDiff) !!}</p></div>
                        <div><p class="text-gray-500">Content</p>
                            @if(\App\Support\TextDiff::same($bodyDiff))<p class="text-gray-500">No change to the content.</p>
                            @else<div class="whitespace-pre-line leading-relaxed">{!! $mark($bodyDiff) !!}</div>@endif
                        </div>
                        @if($itemsChanged)<p class="rounded bg-gold-50 px-3 py-2 text-gold-900">The items or amounts changed: compare the two versions below.</p>@endif
                        @if($papersAdded || $papersGone)
                            <div><p class="text-gray-500">Papers</p>
                                @foreach($papersAdded as $p)<p class="text-green-800">+ {{ $p }}</p>@endforeach
                                @foreach($papersGone as $p)<p class="text-red-800">− {{ $p }}</p>@endforeach
                            </div>
                        @endif
                    </div>
                </section>
            @endif

            <article class="card">
                <div class="card-header"><h2 class="font-semibold">Version {{ $version->number }} as saved</h2></div>
                <div class="card-body space-y-3 text-sm">
                    <p class="font-semibold uppercase">{{ $version->subject }}</p>
                    <div class="trix-content prose max-w-none">{!! \App\Support\HtmlBody::clean($version->body) !!}</div>
                    @if($version->items)
                        <div class="table-wrap">
                            <table class="table">
                                <thead><tr><th>Description</th><th class="text-right">Quantity</th><th class="text-right">Amount</th></tr></thead>
                                <tbody>
                                @foreach($version->items as $item)
                                    <tr><td>{{ $item['description'] ?? '' }}</td><td class="text-right">{{ $item['quantity'] ?? '' }} {{ $item['unit'] ?? '' }}</td><td class="text-right">{{ isset($item['amount']) ? '₦'.number_format((float) $item['amount'], 2) : '' }}</td></tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    @if($version->attachment_names)<p class="text-xs text-gray-500">Papers: {{ implode(', ', $version->attachment_names) }}</p>@endif
                </div>
            </article>
        </div>

        <aside class="min-w-0 space-y-4">
            <form method="GET" class="card card-body space-y-2 text-sm">
                <label for="with" class="form-label">Compare with</label>
                <select id="with" name="with" class="form-input" data-autosubmit>
                    @foreach($versions->reverse() as $v)
                        @continue($v->is($version))
                        <option value="{{ $v->number }}" @selected($other?->is($v))>Version {{ $v->number }} · {{ $v->stageLabel() }} · {{ $v->updated_at->format('j M, H:i') }}</option>
                    @endforeach
                </select>
                <noscript><button class="btn-secondary btn-sm">Compare</button></noscript>
            </form>
            <section class="card card-body text-xs text-gray-500">
                The current document is what counts. Versions show how its text came to be: who changed it, when, and why.
            </section>
        </aside>
    </div>
</x-app-layout>
