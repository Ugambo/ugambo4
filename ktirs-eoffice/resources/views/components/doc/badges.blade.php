@props(['document', 'status' => true])
<span class="inline-flex flex-wrap items-center gap-1">
    <span class="badge {{ $document->type->badgeClasses() }}">{{ $document->type->label() }}</span>
    @if($document->urgency !== \App\Enums\Urgency::Normal)
        <span class="badge {{ $document->urgency->badgeClasses() }}">{{ $document->urgency->label() }}</span>
    @endif
    @if($document->is_confidential)
        <span class="badge bg-gray-900 text-white">Confidential</span>
    @endif
    @if($status)
        <span class="badge {{ $document->status->badgeClasses() }}">{{ $document->status->label() }}</span>
    @endif
</span>
