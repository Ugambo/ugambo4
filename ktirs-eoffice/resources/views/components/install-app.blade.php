@props(['tone' => 'light'])
{{-- "Install app": hidden until the browser offers to install the e-Office (resources/js/install-app.js); on an iPhone or iPad, a note instead --}}
@php
    $button = $tone === 'dark'
        ? 'text-brand-100 hover:bg-white/10 hover:text-white'
        : 'text-brand-800 hover:bg-brand-50';
    $note = $tone === 'dark' ? 'text-brand-200' : 'text-gray-500';
@endphp
<button type="button" data-install-app {{ $attributes->merge(['class' => 'hidden items-center gap-2 rounded-md px-3 py-1.5 text-left text-sm font-medium '.$button]) }}>
    <x-icon name="device-phone" class="h-5 w-5 shrink-0" /> <span>Install the e-Office app</span>
</button>
<p data-install-ios class="hidden px-3 py-1 text-xs leading-relaxed {{ $note }}">
    To install on this iPhone or iPad: tap <strong>Share</strong>, then <strong>Add to Home Screen</strong>.
</p>
