<section class="card" aria-label="Signatures">
    <div class="card-header">
        <h2 class="font-semibold">Signatures</h2>
        @if($latest = $document->pdfs->last())
            <a href="{{ route('verify.show', $latest->verification_code) }}" class="text-xs text-brand-700 hover:underline" target="_blank" rel="noopener">Verify</a>
        @endif
    </div>
    <ul class="divide-y divide-gray-100">
        @foreach($document->signatures as $sig)
            <li class="px-4 py-2.5 text-sm">
                <span class="font-semibold">{{ $sig->signer_name }}</span>
                <span class="text-gray-600">· {{ $sig->signer_designation }}</span>
                <span class="block text-xs text-gray-500">{{ $sig->label() }} · {{ $sig->signed_at->format('j M Y, H:i') }}@if($sig->with_stamp) · stamped @endif</span>
            </li>
        @endforeach
    </ul>
    @if($document->pdfs->isNotEmpty())
        <div class="border-t border-gray-100 px-4 py-2.5 text-xs text-gray-600">
            Latest code <span class="font-mono font-semibold">{{ $document->pdfs->last()->verification_code }}</span>
            @if($document->pdfs->count() > 1)
                · Earlier versions:
                @foreach($document->pdfs->slice(0, -1) as $p)
                    <a href="{{ route('documents.pdf', [$document, 'version' => $p->version]) }}" target="_blank" rel="noopener" class="text-brand-700 underline">v{{ $p->version }}</a>@unless($loop->last), @endunless
                @endforeach
            @endif
        </div>
    @endif
</section>
