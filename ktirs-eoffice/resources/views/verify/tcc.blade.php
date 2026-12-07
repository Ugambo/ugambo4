<x-guest-layout>
    @if($app->isValid())
        <div class="rounded-md border border-brand-300 bg-brand-50 p-4 text-brand-900">
            <p class="text-lg font-bold">✔ Genuine tax clearance certificate</p>
            <p class="mt-1 text-sm">Issued by the {{ \App\Models\Setting::get('org_short_name') }}. Valid until {{ $app->expires_on->format('j F Y') }}.</p>
        </div>
    @else
        <div class="rounded-md border border-gold-300 bg-gold-50 p-4 text-gold-900">
            <p class="text-lg font-bold">✔ Genuine certificate — expired</p>
            <p class="mt-1 text-sm">It was issued by the {{ \App\Models\Setting::get('org_short_name') }} and was valid until {{ $app->expires_on?->format('j F Y') }}. It is no longer in force.</p>
        </div>
    @endif

    <dl class="mt-4 grid grid-cols-[7rem_1fr] gap-x-3 gap-y-1.5 text-sm">
        <dt class="text-gray-500">Certificate</dt><dd class="font-mono font-semibold">{{ $app->tcc_number }}</dd>
        <dt class="text-gray-500">Taxpayer</dt><dd>{{ $app->taxpayer->name }}</dd>
        @if($app->taxpayer->tin)<dt class="text-gray-500">TIN</dt><dd class="font-mono">{{ $app->taxpayer->tin }}</dd>@endif
        <dt class="text-gray-500">Issued</dt><dd>{{ $app->issued_on->format('j F Y') }}</dd>
        <dt class="text-gray-500">Code</dt><dd class="font-mono">{{ $app->verify_code }}</dd>
    </dl>
    <p class="mt-4 text-sm text-gray-600">Check that the name, TIN and certificate number on the paper you hold are exactly these.</p>

    @if($canOpen)
        <a href="{{ route('tax-admin.tcc.show', $app) }}" class="btn-primary mt-4 w-full">Open in e-Office</a>
    @endif
    <p class="mt-4 text-center text-xs"><a href="{{ route('verify.index') }}" class="text-gray-500 underline">Check another code</a></p>
</x-guest-layout>
