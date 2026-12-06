{{-- A list item styled like a file jacket. --}}
@props(['document', 'mode' => 'inbox', 'sla' => 3])
@php
    $days = $document->daysPending();
    $overdue = $document->isOpen() && $days > $sla;
    $edge = match ($document->urgency) {
        \App\Enums\Urgency::VeryUrgent => 'border-l-red-600',
        \App\Enums\Urgency::Urgent => 'border-l-gold-500',
        default => 'border-l-brand-600',
    };
    $from = $document->latestTransfer?->from;
    $forOther = $mode === 'inbox' && $document->current_holder_id !== auth()->id();
@endphp
<a href="{{ route('documents.show', $document) }}" class="block rounded-md border border-l-4 {{ $edge }} border-gray-200 bg-[#fffdf6] p-3 shadow-sm transition hover:shadow-md sm:p-4">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="font-mono font-semibold text-gray-700">{{ $document->displayReference() }}</span>
                <x-doc.badges :document="$document" :status="$mode !== 'inbox'" />
                @if($document->attachments_count)<span class="text-gray-500" title="Attachments">📎 {{ $document->attachments_count }}</span>@endif
            </div>
            <p class="mt-1 truncate text-sm font-semibold text-gray-900 sm:text-base">{{ $document->subject }}</p>
            <p class="mt-0.5 text-xs text-gray-600">
                @if($mode === 'inbox')
                    From {{ $from?->name ?? $document->creator->name }}
                    @if($forOther)<span class="ml-1 rounded bg-gold-100 px-1.5 py-0.5 font-medium text-gold-800">For {{ $document->holder->name }}</span>@endif
                @elseif($mode === 'drafts')
                    Last saved {{ $document->updated_at->diffForHumans() }}
                @else
                    By {{ $document->creator->name }}@if($document->directorate) · {{ $document->directorate->abbreviation }}@endif
                    · {{ $document->holder ? 'Now with '.$document->holder->name : $document->status->label() }}
                @endif
                @if($document->type->hasAmounts() && $document->total_amount !== null)
                    · <span class="font-medium">₦{{ number_format((float) $document->total_amount, 2) }}</span>
                @endif
            </p>
        </div>
        @if($document->isOpen() && $mode !== 'drafts')
            <div class="shrink-0 text-right">
                <div @class(['text-lg font-bold leading-none', 'text-red-600' => $overdue, 'text-gray-800' => ! $overdue])>{{ $days }}</div>
                <div class="text-[11px] text-gray-500">{{ $days === 1 ? 'day' : 'days' }} pending</div>
                @if($overdue)<div class="mt-0.5 text-[11px] font-semibold uppercase text-red-600">Overdue</div>@endif
            </div>
        @else
            <div class="shrink-0 text-right text-xs text-gray-500">{{ ($document->sent_at ?? $document->updated_at)->format('j M Y') }}</div>
        @endif
    </div>
</a>
