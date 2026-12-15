@props(['route', 'icon', 'label', 'match' => null, 'soon' => false, 'count' => null])
@php $active = request()->routeIs(...(array) ($match ?? $route)); @endphp
<a href="{{ route($route) }}"
   @class([
       'group flex items-center gap-3 rounded-md border-l-[3px] px-3 py-1.5 text-sm font-medium transition',
       'border-gold-400 bg-white/15 text-white' => $active,
       'border-transparent text-brand-100 hover:bg-white/10 hover:text-white' => ! $active,
   ])
   @if($active) aria-current="page" @endif>
    <x-icon :name="$icon" class="h-5 w-5 shrink-0 {{ $active ? 'text-gold-300' : 'text-brand-300 group-hover:text-gold-300' }}" />
    <span class="flex-1 truncate">{{ $label }}</span>
    @if($count)
        <span class="rounded-full bg-gold-500 px-2 py-0.5 text-[11px] font-bold text-brand-950">{{ $count }}</span>
    @endif
    @if($soon)
        <span class="rounded bg-brand-950/40 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-brand-300">Soon</span>
    @endif
</a>
