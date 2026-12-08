@php
    $me = auth()->user();
    $officeQ = isset($office) && \App\Support\DiaryAccess::viewableOffices($me)->count() > 1 ? ['office' => $office->id] : [];
    $keeps = \App\Support\DiaryAccess::viewableOffices($me)->isNotEmpty();
@endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Diary">
    @foreach(array_filter([
        $keeps ? ['Diary', route('diary.index', $officeQ), request()->routeIs('diary.index', 'diary.create', 'diary.entries.*')] : null,
        $keeps ? ['Appointment requests', route('diary.requests.index', $officeQ), request()->routeIs('diary.requests.*')] : null,
        $keeps ? ['Visitors', route('diary.visitors.index', $officeQ), request()->routeIs('diary.visitors.*')] : null,
        $keeps ? ['Reports', route('diary.reports'), request()->routeIs('diary.reports')] : null,
        ['My appointments', route('diary.mine'), request()->routeIs('diary.mine')],
    ]) as [$label, $url, $on])
        <a href="{{ $url }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
