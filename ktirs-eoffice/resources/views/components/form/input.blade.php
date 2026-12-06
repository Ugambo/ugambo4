@props(['name', 'label', 'value' => null, 'type' => 'text', 'help' => null, 'required' => false])
@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.'); // meta[payee] → meta.payee
    $id = str_replace('.', '_', $key);
@endphp
<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" class="form-label">{{ $label }}@if($required)<span class="text-red-600"> *</span>@endif</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($key, $value) }}" @required($required)
           {{ $attributes->except('class')->merge(['class' => 'form-input']) }}>
    @if($help)<p class="form-help">{{ $help }}</p>@endif
    @error($key)<p class="form-error">{{ $message }}</p>@enderror
</div>
