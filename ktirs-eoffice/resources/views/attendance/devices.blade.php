<x-app-layout title="Fingerprint clocks">
    <x-slot name="header">Fingerprint clocks</x-slot>
    @include('attendance.nav')

    @if(session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>@endif

    <div class="mb-5 rounded-md border border-brand-100 bg-brand-50 px-4 py-3 text-sm text-brand-900">
        Staff clock in and out with their thumb on the ZKTeco clock at the gate of headquarters or their area office; the
        first touch of the day is the time in, the last (ten minutes or more later) the time out. Fingerprints stay on the
        device. <strong>Now:</strong>
        @if($method === 'device')
            staff of an office with a clock in use can no longer clock in from the dashboard.
        @else
            the dashboard button still works for everyone (changeover). When every office's clock is in use and staff are
            enrolled, choose <em>Fingerprint clocks only</em> in Admin → Settings → Attendance.
        @endif
    </div>

    {{-- Devices --}}
    <div class="card mb-6">
        <div class="card-header"><h3 class="font-semibold">Devices</h3><span class="text-xs text-gray-500">{{ $withIds }} officer(s) have a device ID; the others are matched by file number</span></div>
        <div class="divide-y divide-gray-100">
            @forelse($devices as $d)
                <div class="px-5 py-4 text-sm">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <span class="font-semibold text-gray-900">{{ $d->name }}</span>
                            <span class="text-xs text-gray-500">· {{ $d->placeLabel() }} · S/N {{ $d->serial_number }}</span>
                            <div class="mt-0.5 text-xs text-gray-600">
                                Last heard from {{ $d->last_seen_at ? $d->last_seen_at->diffForHumans().' ('.$d->last_seen_at->format('j M H:i').')' : 'never' }}@if($d->last_ip), at {{ $d->last_ip }}@endif
                                · last clock-in {{ $d->last_punch_at?->format('j M H:i') ?? 'none yet' }} · {{ number_format($d->punches_count) }} kept
                                @if($d->firmware) · {{ $d->firmware }}@endif
                            </div>
                            @if($d->last_problem)<p class="mt-1 text-xs text-amber-700">{{ $d->last_problem }}</p>@endif
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if($d->isSilent() && \App\Support\WorkingDays::isWorkingDay(today()))<span class="badge bg-amber-100 text-amber-800">Silent</span>@endif
                            <span @class(['badge', 'bg-green-100 text-green-800' => $d->status === 'active', 'bg-amber-100 text-amber-800' => $d->status === 'pending', 'bg-gray-100 text-gray-700' => $d->status === 'disabled'])>{{ $d->statusLabel() }}</span>
                        </div>
                    </div>

                    <details class="mt-2" @if($d->status === 'pending') open @endif>
                        <summary class="cursor-pointer text-xs font-medium text-brand-700">{{ $d->status === 'pending' ? 'Approve this device' : 'Details' }}</summary>
                        <form method="POST" action="{{ route('attendance.devices.update', $d) }}" class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            @csrf
                            <div><label for="n{{ $d->id }}" class="form-label">Name</label><input id="n{{ $d->id }}" name="name" value="{{ $d->name }}" maxlength="100" required class="form-input"></div>
                            <div><label for="o{{ $d->id }}" class="form-label">Office</label>
                                <select id="o{{ $d->id }}" name="department_id" class="form-input"><option value="">Headquarters</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected($d->department_id === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
                            <div><label for="l{{ $d->id }}" class="form-label">Where (e.g. Main gate)</label><input id="l{{ $d->id }}" name="location" value="{{ $d->location }}" maxlength="150" class="form-input"></div>
                            <div><label for="i{{ $d->id }}" class="form-label">Only from these addresses</label><input id="i{{ $d->id }}" name="allowed_ips" value="{{ $d->allowed_ips }}" maxlength="500" class="form-input" placeholder="The office's internet address"></div>
                            <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-4">
                                @if($d->status === 'pending')
                                    <button name="action" value="approve" class="btn-primary btn-sm">Approve and use</button>
                                    <span class="text-xs text-gray-500">Approve only a serial number you can see on your own device (System → Device info).</span>
                                @else
                                    <button class="btn-secondary btn-sm">Save</button>
                                    @if($d->status === 'active')
                                        <button name="action" value="disable" class="btn-danger btn-sm" data-confirm="Switch off {{ $d->name }}? Nothing it sends is accepted until it is switched on again.">Switch off</button>
                                    @else
                                        <button name="action" value="enable" class="btn-secondary btn-sm">Switch on</button>
                                    @endif
                                @endif
                            </div>
                        </form>
                    </details>

                    @if($d->status === 'active')
                        <form method="POST" action="{{ route('attendance.devices.upload', $d) }}" enctype="multipart/form-data" class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                            @csrf
                            <label for="f{{ $d->id }}" class="text-gray-600">Upload its USB file (attlog .dat or CSV):</label>
                            <input id="f{{ $d->id }}" type="file" name="file" accept=".dat,.txt,.csv" required class="text-xs">
                            <button class="btn-secondary btn-sm">Upload</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="px-5 py-6 text-center text-sm text-gray-500">No fingerprint clock yet. Set the e-Office address on a device (below) and it appears here for approval, or register it by hand.</p>
            @endforelse
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Device IDs --}}
        <div class="card">
            <div class="card-header"><h3 class="font-semibold">Device IDs</h3></div>
            <div class="p-5 text-sm">
                <p class="mb-3 text-gray-600">Enrol each officer on the device with their <strong>file number</strong> as the user ID where the device takes it; where it only takes figures, give the officer a number here and enrol them under it.</p>
                <form method="POST" action="{{ route('attendance.devices.assign') }}" class="space-y-3">
                    @csrf
                    <div><label class="form-label">Officer</label><x-picker name="staff_record_id" :options="$staffOptions" placeholder="Type a name or file number…" /></div>
                    <div><label for="pin" class="form-label">Device ID</label><input id="pin" name="pin" maxlength="30" class="form-input w-48" placeholder="e.g. 1024"><p class="mt-1 text-xs text-gray-500">Leave blank to go back to the file number.</p></div>
                    <button class="btn-primary btn-sm">Save device ID</button>
                </form>
            </div>
        </div>

        {{-- Unknown IDs --}}
        <div class="card">
            <div class="card-header"><h3 class="font-semibold">Clock-ins nobody owns</h3><span class="text-xs text-gray-500">Device IDs no officer has</span></div>
            <div class="divide-y divide-gray-100">
                @forelse($unknown as $u)
                    <form method="POST" action="{{ route('attendance.devices.assign') }}" class="flex flex-wrap items-end gap-2 px-5 py-3 text-sm">
                        @csrf
                        <input type="hidden" name="pin" value="{{ $u->pin }}">
                        <div class="w-40"><span class="font-mono font-semibold">{{ $u->pin }}</span><div class="text-xs text-gray-500">{{ $u->n }} clock-in(s), last {{ \Illuminate\Support\Carbon::parse($u->last_at)->format('j M H:i') }}</div></div>
                        <div class="min-w-0 flex-1"><label class="sr-only">Officer for {{ $u->pin }}</label><x-picker name="staff_record_id" :options="$staffOptions" placeholder="Whose ID is this?" /></div>
                        <button class="btn-secondary btn-sm">Give to</button>
                    </form>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-gray-500">Every clock-in is matched to an officer.</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Recent clock-ins --}}
    <div class="card mt-6">
        <div class="card-header"><h3 class="font-semibold">Latest clock-ins</h3></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr><th class="px-4 py-2">Time</th><th class="px-4 py-2">Officer</th><th class="px-4 py-2">Device ID</th><th class="px-4 py-2">Clock</th><th class="px-4 py-2">How</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($recent as $p)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-2">{{ $p->punched_at->format('D j M H:i') }}</td>
                            <td class="px-4 py-2">{{ $p->staff?->displayName() ?? '— not matched' }}</td>
                            <td class="px-4 py-2 font-mono">{{ $p->pin }}</td>
                            <td class="px-4 py-2">{{ $p->device?->name }}</td>
                            <td class="px-4 py-2 text-gray-500">{{ $p->source === 'upload' ? 'USB file' : 'Sent by the clock' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-gray-500">None yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        {{-- Setting up a device --}}
        <div class="card p-5 text-sm">
            <h3 class="mb-2 font-semibold">Setting up a ZKTeco clock</h3>
            <ol class="list-decimal space-y-1 pl-5 text-gray-700">
                <li>Connect it to the office network (cable or Wi-Fi) with internet access.</li>
                <li>On the device: <em>Comm. → Cloud Server Setting</em> (ADMS). Server address: <span class="font-mono">{{ parse_url($serverUrl, PHP_URL_HOST) }}</span>; port <span class="font-mono">{{ str_starts_with($serverUrl, 'https') ? '443' : '80' }}</span>; HTTPS <strong>{{ str_starts_with($serverUrl, 'https') ? 'on' : 'off' }}</strong>; proxy off.</li>
                <li>Check the date, time and time zone on the device (<em>System → Date Time</em>).</li>
                <li>Within a minute it appears above as <em>Waiting for approval</em>: check the serial number, name it, choose its office and approve.</li>
                <li>Enrol staff on the device (<em>User Mgt. → New User</em>) under their file number or the device ID given here, with two fingers each.</li>
            </ol>
            <p class="mt-2 text-xs text-gray-500">A clock that cannot reach the internet still works: export its attendance to a USB stick (<em>Data Mgt. → Download → Attendance</em>) and upload the file above, daily or weekly.</p>
        </div>

        {{-- Register by hand --}}
        <div class="card p-5 text-sm">
            <h3 class="mb-2 font-semibold">Register a device by hand</h3>
            <p class="mb-3 text-gray-600">For a clock that will only be read by USB file, or to add one before it is connected.</p>
            <form method="POST" action="{{ route('attendance.devices.store') }}" class="grid gap-3 sm:grid-cols-2">
                @csrf
                <div><label for="new_name" class="form-label">Name</label><input id="new_name" name="name" value="{{ old('name') }}" maxlength="100" required class="form-input" placeholder="HQ main gate"></div>
                <div><label for="new_sn" class="form-label">Serial number</label><input id="new_sn" name="serial_number" value="{{ old('serial_number') }}" maxlength="60" required class="form-input font-mono"></div>
                <div><label for="new_office" class="form-label">Office</label>
                    <select id="new_office" name="department_id" class="form-input"><option value="">Headquarters</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected(old('department_id') == $o->id)>{{ $o->name }}</option>@endforeach</select></div>
                <div><label for="new_loc" class="form-label">Where</label><input id="new_loc" name="location" value="{{ old('location') }}" maxlength="150" class="form-input" placeholder="Main gate"></div>
                <div class="sm:col-span-2"><label for="new_ips" class="form-label">Only from these addresses (optional)</label><input id="new_ips" name="allowed_ips" value="{{ old('allowed_ips') }}" maxlength="500" class="form-input" placeholder="e.g. 102.89.4.20"></div>
                <div class="sm:col-span-2"><button class="btn-primary btn-sm">Register</button></div>
            </form>
        </div>
    </div>
</x-app-layout>
