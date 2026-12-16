<x-guest-layout>
    @if(! $card || ! $card->printed_at)
        <div class="rounded-md border border-red-300 bg-red-50 p-4 text-red-800">
            <p class="text-lg font-bold">✖ No such card</p>
            <p class="mt-1 text-sm">No {{ \App\Models\Setting::get('org_short_name') }} staff ID card {{ $code !== '' ? 'has the code '.$code : 'matches this QR code' }}. The card may be forged; do not accept it.</p>
        </div>
    @elseif($card->isValid())
        <div class="rounded-md border border-brand-300 bg-brand-50 p-4 text-brand-900">
            <p class="text-lg font-bold">✔ Valid staff ID card</p>
            <p class="mt-1 text-sm">{{ $card->standing() }}. Check that the photo on the card is of the person holding it.</p>
        </div>
    @else
        <div class="rounded-md border border-red-300 bg-red-50 p-4 text-red-800">
            <p class="text-lg font-bold">✖ This card is not valid</p>
            <p class="mt-1 text-sm">{{ $card->standing() }}. Keep the card if you can and tell {{ \App\Models\Setting::get('org_short_name') }} HR.</p>
        </div>
    @endif

    @if($card && $card->printed_at)
        @php $d = (array) $card->details; @endphp
        <div class="mt-4 flex gap-4">
            @if($showPhoto)
                <img src="{{ route('id-cards.verify.photo', $card->verification_code) }}" alt="Photo on the HR record" class="h-28 w-24 shrink-0 rounded border border-gray-200 object-cover">
            @endif
            <dl class="grid flex-1 grid-cols-[7rem_1fr] gap-x-3 gap-y-1.5 text-sm">
                <dt class="text-gray-500">Card</dt><dd class="font-mono font-semibold">{{ $card->number }}</dd>
                <dt class="text-gray-500">Name</dt><dd>{{ $d['name'] ?? '' }}</dd>
                <dt class="text-gray-500">Designation</dt><dd>{{ $d['designation'] ?? '' }}</dd>
                <dt class="text-gray-500">Department</dt><dd>{{ $d['department'] ?? '' }}</dd>
                <dt class="text-gray-500">Staff number</dt><dd>{{ $d['staff_number'] ?? '' }}</dd>
                <dt class="text-gray-500">Issued</dt><dd>{{ $card->issued_on?->format('j F Y') }}</dd>
                <dt class="text-gray-500">Expires</dt><dd>{{ $card->expires_on?->format('j F Y') }}</dd>
            </dl>
        </div>
        @unless($showPhoto)
            <p class="mt-3 text-xs text-gray-500">Staff who sign in also see the photo on the HR record.</p>
        @endunless
        @if($canOpen)
            <a href="{{ route('hr.id-cards.show', $card) }}" class="btn-primary mt-4 w-full">Open in e-Office</a>
        @endif
    @endif
</x-guest-layout>
