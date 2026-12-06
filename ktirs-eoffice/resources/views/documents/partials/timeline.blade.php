{{-- Minute sheet: every movement, oldest first. --}}
<section class="card" aria-label="Minute trail">
    <div class="card-header">
        <h2 class="font-semibold">Minute trail</h2>
        <span class="text-xs text-gray-500">{{ $document->movements->count() }} {{ Str::plural('entry', $document->movements->count()) }}</span>
    </div>
    <ol class="relative space-y-5 px-4 py-4">
        @foreach($document->movements as $m)
            <li class="relative pl-6">
                <span class="absolute left-0 top-1.5 h-3 w-3 rounded-full ring-4 ring-white {{ $m->action->dotClasses() }}"></span>
                @unless($loop->last)<span class="absolute left-[5px] top-5 h-[calc(100%+0.5rem)] w-0.5 bg-gray-200"></span>@endunless
                <div class="text-sm">
                    <span class="font-semibold">{{ $m->actorLabel() }}</span>
                    <span class="text-gray-600">· {{ $m->action->label() }}</span>
                    @if($m->to)<span class="text-gray-600"> → <span class="font-medium text-gray-900">{{ $m->to->name }}</span></span>@endif
                </div>
                <div class="text-xs text-gray-500">
                    {{ $m->created_at->format('D j M Y, H:i') }}
                    @if($m->to && $m->action->transfersHolder())
                        · @if($m->read_at)<span class="text-brand-700">opened {{ $m->read_at->format('j M, H:i') }}</span>@else<span>not yet opened</span>@endif
                    @endif
                </div>
                @if($sig = $document->signatures->firstWhere('movement_id', $m->id))
                    <div class="mt-1 text-xs font-medium text-brand-800">✍ Signed{{ $sig->is_final ? ' — final approval' : '' }}{{ $sig->with_stamp ? ', office stamp applied' : '' }}</div>
                @endif
                @if($m->minute)
                    <blockquote class="mt-1.5 whitespace-pre-line rounded-md border-l-2 border-gray-300 bg-[#fffdf6] px-3 py-2 font-serif text-[15px] italic text-gray-800">{{ $m->minute }}</blockquote>
                @endif
                @foreach($m->attachments as $a)
                    <a href="{{ route('attachments.show', $a) }}" class="mt-1 block text-xs text-brand-700 hover:underline">📎 {{ $a->original_name }}</a>
                @endforeach
            </li>
        @endforeach
        @if($document->isOpen() && $document->holder)
            <li class="relative pl-6 text-sm text-gray-600">
                <span class="absolute left-0 top-1.5 h-3 w-3 animate-pulse rounded-full bg-gold-400 ring-4 ring-white"></span>
                Now with <strong>{{ $document->holder->name }}</strong> · {{ $document->daysPending() }} working {{ Str::plural('day', $document->daysPending()) }}
                @if($document->isOverdue($sla))<span class="ml-1 font-semibold text-red-600">overdue</span>@endif
            </li>
        @endif
    </ol>
</section>
