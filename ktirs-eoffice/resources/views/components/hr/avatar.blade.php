@props(['staff', 'size' => 'h-10 w-10 text-sm'])
@if($staff->photo_path)
    <img src="{{ route('hr.staff.photo', $staff) }}" alt="" class="{{ $size }} shrink-0 rounded-full object-cover ring-1 ring-gray-200" loading="lazy">
@else
    <span class="{{ $size }} inline-flex shrink-0 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-800" aria-hidden="true">{{ $staff->initials() }}</span>
@endif
