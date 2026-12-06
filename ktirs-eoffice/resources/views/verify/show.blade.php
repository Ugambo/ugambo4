<x-guest-layout>
    @if(! $pdf)
        <div class="rounded-md border border-red-200 bg-red-50 p-4 text-red-800">
            <p class="text-lg font-bold">✖ Not recognised</p>
            <p class="mt-1 text-sm">No signed document has the code <span class="font-mono font-semibold">{{ $code }}</span>. Check the code, or treat the document as not genuine.</p>
        </div>
    @else
        <div @class(['rounded-md border p-4', 'border-brand-300 bg-brand-50 text-brand-900' => $isLatest, 'border-gold-300 bg-gold-50 text-gold-900' => ! $isLatest])>
            <p class="text-lg font-bold">✔ Genuine {{ strtolower($document->type->label()) }}</p>
            <p class="mt-1 text-sm">
                Issued by the {{ \App\Models\Setting::get('org_short_name') }} e-Office (signed version {{ $pdf->version }}).
                @unless($isLatest)
                    <strong>A later signed version (v{{ $latestVersion }}) exists</strong>: it carries further signatures.
                @endunless
            </p>
        </div>

        <dl class="mt-4 grid grid-cols-[7rem_1fr] gap-x-3 gap-y-1.5 text-sm">
            <dt class="text-gray-500">Reference</dt><dd class="font-mono font-semibold">{{ $document->reference }}</dd>
            <dt class="text-gray-500">Date</dt><dd>{{ $document->sent_at?->format('j F Y') }}</dd>
            <dt class="text-gray-500">Signed version</dt><dd>{{ $pdf->created_at->format('j F Y, H:i') }}</dd>
            @if($canOpen)
                <dt class="text-gray-500">Subject</dt><dd>{{ $document->subject }}</dd>
            @endif
            <dt class="text-gray-500">Code</dt><dd class="font-mono">{{ $pdf->verification_code }}</dd>
        </dl>

        @if($document->is_confidential && ! $canOpen)
            <p class="mt-4 text-sm text-gray-600">This is a confidential document; its signatories are shown only to authorised staff.</p>
        @else
            <h3 class="mt-5 text-sm font-semibold uppercase tracking-wide text-gray-500">Signed by</h3>
            <ul class="mt-1 divide-y divide-gray-100 text-sm">
                @foreach($signatures as $sig)
                    <li class="py-2">
                        <span class="font-semibold">{{ $sig->signer_name }}</span>, {{ $sig->signer_designation }}
                        <span class="block text-xs text-gray-500">{{ $sig->label() }} · {{ $sig->signed_at->format('j M Y, H:i') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="mt-5 border-t border-gray-100 pt-4">
            @isset($fileChecked)
                @if($fileMatches)
                    <p class="mb-3 rounded-md bg-brand-50 p-3 text-sm font-medium text-brand-900">✔ The file you chose is exactly the signed PDF on record. It has not been altered.</p>
                @else
                    <p class="mb-3 rounded-md bg-red-50 p-3 text-sm font-medium text-red-800">✖ The file you chose does not match the signed PDF on record. It may have been altered, or it is a different version.</p>
                @endif
            @endisset
            <form method="POST" action="{{ route('verify.check', $pdf->verification_code) }}" enctype="multipart/form-data" class="space-y-2">
                @csrf
                <label class="form-label" for="file">Check a PDF file has not been altered</label>
                <input id="file" type="file" name="file" accept=".pdf,application/pdf" required class="block w-full text-sm">
                @error('file')<p class="form-error">{{ $message }}</p>@enderror
                <button class="btn-secondary btn-sm">Check file</button>
            </form>
        </div>

        @if($canOpen)
            <a href="{{ route('documents.show', $document) }}" class="btn-primary mt-4 w-full">Open in e-Office</a>
        @endif
    @endif
    <p class="mt-4 text-center text-xs"><a href="{{ route('verify.index') }}" class="text-gray-500 underline">Check another code</a></p>
</x-guest-layout>
