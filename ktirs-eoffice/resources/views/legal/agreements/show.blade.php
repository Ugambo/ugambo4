<x-app-layout :title="$agreement->number">
    <x-slot name="header">{{ $agreement->title }}</x-slot>
    @include('legal.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $agreement->number }}</span>
        <span class="badge {{ $agreement->stateClasses() }}">{{ $agreement->stateLabel() }}</span>
        @if($officer && ! $agreement->isTerminated())<a href="{{ route('legal.agreements.edit', $agreement) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">With</dt><dd>{{ $agreement->counterparty }}</dd></div>
                    <div><dt class="text-gray-500">Kind</dt><dd>{{ $agreement->kind->label() }}</dd></div>
                    <div><dt class="text-gray-500">Department responsible</dt><dd>{{ $agreement->directorate?->name ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Value</dt><dd>{{ $agreement->value !== null ? '₦'.number_format((float) $agreement->value, 2) : '—' }}</dd></div>
                    <div><dt class="text-gray-500">Signed</dt><dd>{{ $agreement->signed_on?->format('j M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Runs</dt><dd>{{ $agreement->starts_on?->format('j M Y') ?? '—' }} to {{ $agreement->ends_on?->format('j M Y') ?? 'no end date' }}</dd></div>
                    @if($agreement->review)<div class="sm:col-span-2"><dt class="text-gray-500">Reviewed by Legal</dt><dd>
                        <a href="{{ route('legal.advice.show', $agreement->review) }}" class="text-brand-700 hover:underline">{{ $agreement->review->number }}</a> {{ $agreement->review->subject }}</dd></div>@endif
                    @if($agreement->notes)<div class="sm:col-span-2"><dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $agreement->notes }}</dd></div>@endif
                    @if($agreement->isTerminated())<div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Terminated {{ $agreement->terminated_on->format('j M Y') }}</dt><dd class="whitespace-pre-line">{{ $agreement->termination_reason }}</dd></div>@endif
                </dl>
            </section>

            @if($agreement->attachments->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Papers</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($agreement->attachments->sortByDesc('id') as $a)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('legal.agreements.attachment', [$agreement, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a>
                                <span class="text-xs text-gray-500">{{ $a->created_at->format('j M Y') }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">History</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($agreement->events->sortByDesc('id') as $e)
                        <li class="flex gap-3 px-4 py-2.5"><span class="w-24 shrink-0 text-gray-500">{{ $e->created_at->format('j M Y') }}</span>
                            <div class="min-w-0"><span class="badge mr-1 bg-gray-100 text-gray-700">{{ $e->actionLabel() }}</span>
                                @if($e->action === 'renewed')<span>{{ $e->previous_end?->format('j M Y') ?? 'No end date' }} → {{ $e->new_end?->format('j M Y') ?? 'no end date' }}. </span>@endif
                                <span class="whitespace-pre-line">{{ $e->note }}</span>
                                <div class="text-xs text-gray-500">{{ $e->user->name }}</div></div></li>
                    @endforeach
                </ol>
                @if($officer)
                    <form method="POST" action="{{ route('legal.agreements.note', $agreement) }}" enctype="multipart/form-data" class="space-y-2 border-t border-gray-100 p-4 text-sm">@csrf
                        <label for="note" class="form-label">Add a note or papers (performance bond, correspondence)</label>
                        <textarea id="note" name="note" rows="2" required maxlength="2000" class="form-input"></textarea>
                        @error('note')<p class="form-error">{{ $message }}</p>@enderror
                        <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                        <button class="btn-secondary btn-sm">Add</button>
                    </form>
                @endif
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($officer && ! $agreement->isTerminated())
                <form method="POST" action="{{ route('legal.agreements.renew', $agreement) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Renewed or extended</p>
                    <label for="ends_on" class="form-label">Now ends (blank: no end date)</label>
                    <input id="ends_on" name="ends_on" type="date" min="{{ today()->toDateString() }}" class="form-input">
                    @error('ends_on')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="value" type="number" step="0.01" min="0" placeholder="New value (₦), if it changed" aria-label="New value" class="form-input">
                    <textarea name="note" rows="2" required maxlength="2000" placeholder="By what (letter of extension, addendum)" aria-label="Note" class="form-input"></textarea>
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <button class="btn-primary btn-sm">Record the renewal</button>
                </form>
            @endif
            @if($manager && ! $agreement->isTerminated())
                <form method="POST" action="{{ route('legal.agreements.terminate', $agreement) }}" class="card card-body space-y-2 text-sm" onsubmit="return confirm('Record that this agreement was terminated?')">@csrf
                    <p class="font-semibold">Terminated</p>
                    <input name="terminated_on" type="date" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" aria-label="Terminated on" class="form-input">
                    @error('terminated_on')<p class="form-error">{{ $message }}</p>@enderror
                    <textarea name="reason" rows="2" required maxlength="2000" placeholder="Why, and by what notice" aria-label="Reason" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Record the termination</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
