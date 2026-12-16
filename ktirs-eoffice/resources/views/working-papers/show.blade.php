<x-app-layout :title="$paper->reference.' · '.$owner->number">
    <x-slot name="header">{{ $paper->reference }}: {{ $paper->title }}</x-slot>
    @include($paper->isInternal() ? 'internal-audit.partials.nav' : 'tax-audit.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $paper->status->badgeClasses() }}">{{ $paper->status->label() }}</span>
        <span class="text-sm text-gray-600">{{ $paper->isInternal() ? 'Internal audit' : 'Tax audit case' }} <a href="{{ $paper->ownerUrl() }}" class="font-mono text-brand-700 hover:underline">{{ $owner->number }}</a>
            · {{ $paper->isInternal() ? $owner->title : $owner->taxpayer_name ?? '' }}</span>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            @if($canEdit)
                <form method="POST" action="{{ route('working-papers.update', $paper) }}" enctype="multipart/form-data" class="card card-body space-y-3 text-sm">@csrf @method('PUT')
                    @if($paper->status->value === 'returned' && $paper->review_note)
                        <p class="rounded bg-gold-50 p-3 text-gold-900"><strong>Returned by {{ $paper->reviewer?->name }}:</strong> {{ $paper->review_note }}</p>
                    @endif
                    @include('working-papers.fields', ['paper' => $paper])
                    <button class="btn-primary btn-sm">Save</button>
                </form>
            @else
                <section class="card">
                    <dl class="card-body space-y-3 text-sm">
                        @if($paper->objective)<div><dt class="text-gray-500">Objective</dt><dd class="whitespace-pre-line">{{ $paper->objective }}</dd></div>@endif
                        <div><dt class="text-gray-500">Work done</dt><dd class="whitespace-pre-line">{{ $paper->work_done }}</dd></div>
                        @if($paper->results)<div><dt class="text-gray-500">Results and exceptions</dt><dd class="whitespace-pre-line">{{ $paper->results }}</dd></div>@endif
                        <div><dt class="text-gray-500">Conclusion</dt><dd class="whitespace-pre-line">{{ $paper->conclusion ?: '—' }}</dd></div>
                    </dl>
                </section>
            @endif

            @if($paper->attachments->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Schedules and evidence</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($paper->attachments as $a)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('working-papers.attachment', [$paper, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a>
                                <span class="text-xs text-gray-500">{{ $a->created_at->format('j M Y') }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body space-y-2 text-sm">
                <p><span class="text-gray-500">Prepared by</span><br>{{ $paper->preparer?->name }} · {{ $paper->created_at->format('j M Y') }}</p>
                @if($paper->submitted_at)<p><span class="text-gray-500">Sent for review</span><br>{{ $paper->submitted_at->format('j M Y, g:i a') }}</p>@endif
                @if($paper->reviewed_at)<p><span class="text-gray-500">{{ $paper->status->value === 'reviewed' ? 'Reviewed by' : 'Last returned by' }}</span><br>{{ $paper->reviewer?->name }} · {{ $paper->reviewed_at->format('j M Y') }}</p>
                    @if($paper->review_note && $paper->status->value === 'reviewed')<p class="whitespace-pre-line text-gray-600">{{ $paper->review_note }}</p>@endif
                @endif
                @if($paper->status->value === 'reviewed')<p class="text-xs text-gray-500">Reviewed papers are locked.</p>@endif
            </section>
            @if($canEdit)
                <form method="POST" action="{{ route('working-papers.submit', $paper) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Send for review</p>
                    <p class="text-gray-600">Save your changes first. The lead and the managers are told; you cannot change the paper while it is with them.</p>
                    @error('conclusion')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Send for review</button>
                </form>
            @endif
            @if($canReview && $paper->status->value === 'for_review')
                <form method="POST" action="{{ route('working-papers.review', $paper) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Review</p>
                    <textarea name="review_note" rows="3" maxlength="5000" aria-label="Review note" placeholder="Note (needed if you return it)" class="form-input">{{ old('review_note') }}</textarea>
                    @error('review_note')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap gap-2">
                        <button name="decision" value="reviewed" class="btn-primary btn-sm">Reviewed</button>
                        <button name="decision" value="returned" class="btn-secondary btn-sm">Return for more work</button>
                    </div>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
