@props(['id', 'lines' => 4, 'more' => 'Read more', 'less' => 'Show less'])
{{-- Long text cut to a few lines, with a button to open it in full (resources/js/landing.js shows the button only when the text is longer) --}}
@php
    $clamp = [2 => 'line-clamp-2', 3 => 'line-clamp-3', 4 => 'line-clamp-4', 5 => 'line-clamp-5', 6 => 'line-clamp-6'][(int) $lines] ?? 'line-clamp-4';
@endphp
<div>
    <div id="{{ $id }}" data-clamp="{{ $clamp }}" {{ $attributes->merge(['class' => $clamp]) }}>{{ $slot }}</div>
    <button type="button" data-more="{{ $id }}" data-more-label="{{ $more }}" data-less-label="{{ $less }}" aria-controls="{{ $id }}" aria-expanded="false"
            class="mt-2 hidden text-sm font-semibold text-brand-700 underline-offset-4 hover:text-brand-900 hover:underline">{{ $more }}</button>
</div>
