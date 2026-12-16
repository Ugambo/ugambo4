@php
    $u = auth()->user();
    $links = array_filter([
        ['attendance.index', 'My attendance', true],
        ['attendance.outside', 'Outside duty', true],
        ['attendance.register', 'Daily register', \App\Support\AttendanceAccess::seesRegister($u)],
        ['attendance.month', 'Monthly register', \App\Support\AttendanceAccess::seesRegister($u)],
        ['attendance.summary', 'Summary', \App\Support\AttendanceAccess::seesRegister($u)],
        ['attendance.exceptions', 'Exceptions', \App\Support\AttendanceAccess::seesAll($u)],
        ['attendance.devices.index', 'Fingerprint clocks', \App\Support\AttendanceAccess::managesDevices($u)],
    ], fn ($l) => $l[2]);
@endphp
<nav aria-label="Attendance" class="mb-5 flex flex-wrap gap-1 border-b border-gray-200 text-sm">
    @foreach($links as [$route, $label])
        <a href="{{ route($route) }}" @class(['-mb-px border-b-2 px-3 py-2', 'border-brand-700 font-semibold text-brand-800' => request()->routeIs($route), 'border-transparent text-gray-600 hover:text-brand-700' => ! request()->routeIs($route)])
           @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
