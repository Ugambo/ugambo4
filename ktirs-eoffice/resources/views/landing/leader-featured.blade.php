{{-- The Governor or the Executive Chairman on the landing page: photo, name and title, the profile and the message, each cut to a few lines --}}
@php
    $isChairman = $leader->slot === 'chairman';
    // The Governor's photo is a little bigger than the Chairman's
    $photoSize = $isChairman ? 'w-28 sm:w-32' : 'w-36 sm:w-44';
@endphp
<article class="flex flex-col rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-200 sm:p-7">
    <p class="text-xs font-bold uppercase tracking-wider text-gold-600">{{ $eyebrow }}</p>
    <div class="mt-4 flex items-start gap-5">
        @if($leader->photo_path)
            <img src="{{ route('branding.leader', $leader->slot) }}" alt="{{ $leader->full_name }}" class="aspect-[4/5] shrink-0 rounded-xl object-cover object-top shadow {{ $photoSize }}">
        @else
            <div class="flex aspect-[4/5] shrink-0 items-center justify-center rounded-xl bg-brand-100 text-3xl font-bold text-brand-700 {{ $photoSize }}">{{ $initials($leader->full_name) }}</div>
        @endif
        <div class="min-w-0">
            <h3 class="text-xl font-bold leading-snug text-gray-900">{{ $leader->full_name }}</h3>
            <p class="mt-1.5 text-sm font-medium leading-snug text-brand-700">{{ $leader->displayTitle() }}</p>
        </div>
    </div>

    @if($leader->short_profile)
        <x-read-more id="leader-{{ $leader->slot }}-profile" lines="4" more="Read full profile" class="mt-5 whitespace-pre-line text-sm leading-relaxed text-gray-600">{{ $leader->short_profile }}</x-read-more>
    @endif

    @if($leader->message)
        @if($isChairman)
            <div class="mt-5 rounded-xl bg-brand-50 p-4">
                <h4 class="flex items-center gap-2 text-sm font-semibold text-brand-900"><x-icon name="chat" class="h-4 w-4 text-brand-600" /> Chairman's message</h4>
                <x-read-more id="leader-{{ $leader->slot }}-message" lines="4" more="Read the full message" class="mt-2 whitespace-pre-line text-sm leading-relaxed text-gray-700">{{ $leader->message }}</x-read-more>
            </div>
        @else
            <blockquote class="mt-5 border-l-4 border-gold-400 pl-4">
                <x-read-more id="leader-{{ $leader->slot }}-message" lines="3" more="Read the full message" class="whitespace-pre-line text-sm italic leading-relaxed text-gray-700">{{ $leader->message }}</x-read-more>
            </blockquote>
        @endif
    @endif
</article>
