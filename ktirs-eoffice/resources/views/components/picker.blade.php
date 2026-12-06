{{-- Searchable person picker. Submits name="{{ $name }}" (or name[] when multiple). --}}
@props(['name', 'options' => [], 'selected' => null, 'multiple' => false, 'placeholder' => 'Type a name, rank or directorate…', 'id' => null])
@php $id ??= str_replace(['[', ']', '.'], '_', $name).'_'.\Illuminate\Support\Str::random(4); @endphp
<div x-data="picker(@js($options), @js($selected), {{ $multiple ? 'true' : 'false' }}, @js($name))" class="relative" @click.outside="open = false" @picker-set.window="setFromEvent($event.detail)" {{ $attributes }}>
    <template x-for="id in selected" :key="id">
        <input type="hidden" name="{{ $multiple ? $name.'[]' : $name }}" :value="id">
    </template>

    <div class="mt-1 flex min-h-[38px] flex-wrap items-center gap-1 rounded-md border border-gray-300 bg-white px-2 py-1 shadow-sm focus-within:border-brand-600 focus-within:ring-1 focus-within:ring-brand-600">
        <template x-for="person in chosen" :key="person.id">
            <span class="inline-flex items-center gap-1 rounded bg-brand-50 px-2 py-0.5 text-sm text-brand-900">
                <span x-text="person.name"></span>
                <button type="button" class="text-brand-700 hover:text-red-600" @click="remove(person.id)" :aria-label="'Remove ' + person.name">&times;</button>
            </span>
        </template>
        <input id="{{ $id }}" type="text" x-model="query" autocomplete="off"
               x-show="multiple || selected.length === 0"
               @focus="open = true" @input="open = true; active = 0"
               @keydown.arrow-down.prevent="open = true; move(1)" @keydown.arrow-up.prevent="move(-1)"
               @keydown.enter.prevent="choose(matches[active])" @keydown.escape="open = false"
               @keydown.backspace="if (query === '' && selected.length) remove(selected[selected.length - 1])"
               class="min-w-[8rem] flex-1 border-0 p-1 text-sm focus:ring-0" placeholder="{{ $placeholder }}">
        <button type="button" x-show="!multiple && selected.length" @click="selected = []; $nextTick(() => document.getElementById('{{ $id }}').focus())" class="ml-auto text-xs text-brand-700 hover:underline">Change</button>
    </div>

    <ul x-cloak x-show="open && matches.length" class="absolute z-30 mt-1 max-h-64 w-full overflow-auto rounded-md border border-gray-200 bg-white py-1 text-sm shadow-lg" role="listbox">
        <template x-for="(option, i) in matches" :key="option.id">
            <li @click="choose(option)" @mouseenter="active = i" :class="i === active ? 'bg-brand-50' : ''" class="cursor-pointer px-3 py-2" role="option">
                <span class="font-medium" x-text="option.name"></span>
                <span class="block text-xs text-gray-500" x-text="option.detail"></span>
            </li>
        </template>
    </ul>
</div>
