@props(['attachment'])
@php $label = $attachment->textLabel(); @endphp
@if($label)
    <span {{ $attributes->merge(['class' => 'text-[11px] '.($attachment->text_status === 'done' ? 'text-brand-700' : 'text-gray-400')]) }}
          title="{{ $attachment->text_status === 'empty' ? 'No words could be read from this file, so it is not found by searching its text. A scan is read only when OCR is installed on the server.' : 'Whether the words of this file can be found with Search.' }}">{{ $label }}</span>
@endif
