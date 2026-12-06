@props(['active' => true, 'on' => 'Active', 'off' => 'Inactive'])
<span @class(['badge', 'bg-brand-100 text-brand-800' => $active, 'bg-gray-200 text-gray-700' => ! $active])>{{ $active ? $on : $off }}</span>
