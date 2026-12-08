<x-app-layout :title="$entry->title">
    <x-slot name="header">{{ $entry->title }}</x-slot>
    @include('diary.partials.nav', ['office' => $entry->office])

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <div class="flex flex-wrap items-center gap-2 border-b border-gray-100 px-5 py-3">
                <span class="badge {{ $entry->kindClasses() }}">{{ $entry->kindLabel() }}</span>
                <span @class(['badge', 'bg-gray-100 text-gray-600' => $entry->isCancelled(), 'bg-green-100 text-green-800' => $entry->status === 'held', 'bg-blue-100 text-blue-800' => $entry->isOpen()])>{{ $entry->stateLabel() }}</span>
                <span class="text-sm text-gray-600">{{ \App\Support\Office::label($entry->office) }}</span>
            </div>
            <dl class="grid grid-cols-1 gap-x-6 gap-y-3 p-5 text-sm sm:grid-cols-[10rem_1fr]">
                <dt class="text-gray-500">When</dt><dd class="font-medium">{{ $entry->when() }}</dd>
                @if($entry->location)<dt class="text-gray-500">{{ $entry->isAway() ? 'Where' : 'Venue' }}</dt><dd>{{ $entry->location }}</dd>@endif
                @if($entry->with_whom)<dt class="text-gray-500">With</dt><dd>{{ $entry->with_whom }}@if($officeView && $entry->contact) · {{ $entry->contact }}@endif</dd>@endif
                <dt class="text-gray-500">Principal</dt><dd>{{ $entry->office->name }}@if($entry->office->designation), {{ $entry->office->designation }}@endif</dd>
                <dt class="text-gray-500">Also attending</dt><dd>{{ $entry->attendees->isEmpty() ? '—' : $entry->attendees->pluck('name')->implode(', ') }}</dd>
                @if($entry->request)<dt class="text-gray-500">Asked for by</dt><dd>{{ $entry->request->requester->name }}: {{ $entry->request->subject }}</dd>@endif
                @if($entry->document)<dt class="text-gray-500">Relates to</dt><dd>@if($canOpenDocument)<a href="{{ route('documents.show', $entry->document) }}" class="font-mono text-brand-700 hover:underline">{{ $entry->document->reference }}</a> {{ $entry->document->subject }}@else<span class="font-mono">{{ $entry->document->reference }}</span>@endif</dd>@endif
                @if($officeView && $entry->notes)<dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $entry->notes }}</dd>@endif
                @if($entry->isCancelled())<dt class="text-gray-500">Why cancelled</dt><dd class="whitespace-pre-line">{{ $entry->cancel_reason }}</dd>@endif
                @if($officeView)<dt class="text-gray-500">Booked by</dt><dd>{{ $entry->creator?->name ?? '—' }}, {{ $entry->created_at->format('j M Y, H:i') }}</dd>@endif
            </dl>
            @if($officeView && $entry->visitors->isNotEmpty())
                <div class="border-t border-gray-100 px-5 py-3 text-sm">
                    <h3 class="mb-1 font-medium">Visitors signed in for it</h3>
                    <ul class="space-y-1">@foreach($entry->visitors as $v)<li>{{ $v->arrived_at->format('H:i') }} · {{ $v->name }}@if($v->organisation) ({{ $v->organisation }})@endif · <span class="badge {{ $v->outcomeClasses() }}">{{ $v->outcomeLabel() }}</span></li>@endforeach</ul>
                </div>
            @endif
        </section>

        @if($manages && $entry->isOpen())
            <aside class="space-y-3">
                @if($clashes->isNotEmpty())
                    <div class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">Clashes with: {{ $clashes->map(fn ($c) => $c->timeRange().' '.$c->title)->implode('; ') }}</div>
                @endif
                <div class="card space-y-2 p-4">
                    <a href="{{ route('diary.entries.edit', $entry) }}" class="btn-secondary w-full justify-center">Change or move it</a>
                    @if($entry->starts_at->isPast())
                        <form method="POST" action="{{ route('diary.entries.held', $entry) }}">@csrf<button class="btn-secondary w-full justify-center">Mark held</button></form>
                    @endif
                    @error('status')<p class="form-error">{{ $message }}</p>@enderror
                    <details class="rounded border border-gray-200 p-3" @if($errors->has('reason')) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-red-700">Cancel it</summary>
                        <form method="POST" action="{{ route('diary.entries.cancel', $entry) }}" class="mt-2 space-y-2">@csrf
                            <label for="cancel-reason" class="form-label">Why (those invited are told)</label>
                            <textarea id="cancel-reason" name="reason" rows="2" required maxlength="500" class="form-input">{{ old('reason') }}</textarea>
                            @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                            <button class="btn-danger btn-sm">Cancel the engagement</button>
                        </form>
                    </details>
                </div>
            </aside>
        @endif
    </div>
</x-app-layout>
