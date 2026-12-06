<x-guest-layout>
    @if($circular->isWithdrawn())
        <div class="rounded-md border border-gold-300 bg-gold-50 p-4 text-gold-900">
            <p class="text-lg font-bold">✔ Genuine circular — withdrawn</p>
            <p class="mt-1 text-sm">It was issued by the {{ \App\Models\Setting::get('org_short_name') }} e-Office but was withdrawn on {{ $circular->withdrawn_at->format('j F Y') }}. It is no longer in force.</p>
        </div>
    @else
        <div class="rounded-md border border-brand-300 bg-brand-50 p-4 text-brand-900">
            <p class="text-lg font-bold">✔ Genuine circular</p>
            <p class="mt-1 text-sm">Issued by the {{ \App\Models\Setting::get('org_short_name') }} e-Office.@if($circular->isExpired()) It was in force until {{ $circular->expires_on->format('j F Y') }}.@endif</p>
        </div>
    @endif

    <dl class="mt-4 grid grid-cols-[7rem_1fr] gap-x-3 gap-y-1.5 text-sm">
        <dt class="text-gray-500">Reference</dt><dd class="font-mono font-semibold">{{ $circular->reference }}</dd>
        <dt class="text-gray-500">Date</dt><dd>{{ $circular->published_at->format('j F Y') }}</dd>
        <dt class="text-gray-500">Subject</dt><dd>{{ $circular->title }}</dd>
        <dt class="text-gray-500">Signed by</dt><dd>{{ $circular->issuer->name }}, {{ $circular->issuer->designation ?: $circular->issuer->rank->label() }}</dd>
        <dt class="text-gray-500">Code</dt><dd class="font-mono">{{ $circular->verification_code }}</dd>
    </dl>

    <div class="mt-5 border-t border-gray-100 pt-4">
        @isset($fileChecked)
            @if($fileMatches)
                <p class="mb-3 rounded-md bg-brand-50 p-3 text-sm font-medium text-brand-900">✔ The file you chose is exactly the signed circular on record. It has not been altered.</p>
            @else
                <p class="mb-3 rounded-md bg-red-50 p-3 text-sm font-medium text-red-800">✖ The file you chose does not match the signed circular on record. It may have been altered.</p>
            @endif
        @endisset
        <form method="POST" action="{{ route('verify.check', $circular->verification_code) }}" enctype="multipart/form-data" class="space-y-2">
            @csrf
            <label class="form-label" for="file">Check a PDF file has not been altered</label>
            <input id="file" type="file" name="file" accept=".pdf,application/pdf" required class="block w-full text-sm">
            @error('file')<p class="form-error">{{ $message }}</p>@enderror
            <button class="btn-secondary btn-sm">Check file</button>
        </form>
    </div>

    @if($canOpen)
        <a href="{{ route('circulars.show', $circular) }}" class="btn-primary mt-4 w-full">Open in e-Office</a>
    @endif
    <p class="mt-4 text-center text-xs"><a href="{{ route('verify.index') }}" class="text-gray-500 underline">Check another code</a></p>
</x-guest-layout>
