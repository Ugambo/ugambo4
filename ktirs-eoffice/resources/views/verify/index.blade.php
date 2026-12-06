<x-guest-layout>
    <h2 class="text-lg font-semibold">Verify a signed document</h2>
    <p class="mt-1 text-sm text-gray-600">Enter the verification code printed at the bottom of the PDF, or scan its QR code.</p>
    <form method="GET" action="{{ route('verify.index') }}" class="mt-4 space-y-3">
        <input name="code" class="form-input font-mono uppercase tracking-widest" placeholder="XXXX-XXXX-XXXX" required maxlength="30" autocomplete="off">
        <button class="btn-primary w-full">Check</button>
    </form>
</x-guest-layout>
