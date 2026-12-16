{{-- The protective marking shown at the top of every case page. --}}
<div class="mb-4 rounded-md px-4 py-2 text-center text-xs font-bold uppercase tracking-widest {{ $case->classification->badgeClasses() }}" role="note">
    {{ $case->classification->label() }}: Intelligence &amp; Investigation. Do not copy or pass on.
</div>
