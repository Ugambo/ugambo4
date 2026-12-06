@props(['name', 'label', 'checked' => false, 'help' => null])
<label class="flex items-start gap-2 text-sm">
    <input type="hidden" name="{{ $name }}" value="0">
    <input type="checkbox" name="{{ $name }}" value="1" class="mt-0.5 rounded border-gray-300 text-brand-700 focus:ring-brand-600" @checked(old($name, $checked))>
    <span>{{ $label }}@if($help)<span class="block text-xs text-gray-500">{{ $help }}</span>@endif</span>
</label>
