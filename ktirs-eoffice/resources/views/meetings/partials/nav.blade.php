@php $me = auth()->user(); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Meetings">
    @foreach(array_filter([
        ['meetings.index', 'Meetings', ['meetings.index', 'meetings.show', 'meetings.create', 'meetings.edit']],
        ['meetings.actions.index', 'Action points', 'meetings.actions.*'],
        ['meetings.committees.index', 'Committees', 'meetings.committees.*'],
        \App\Support\MeetingAccess::runsAny($me) ? ['meetings.reports', 'Reports', 'meetings.reports'] : null,
    ]) as [$route, $label, $also])
        @php $on = request()->routeIs(...(array) $also); @endphp
        <a href="{{ route($route) }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
