<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDevice;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Services\Hr\AttendanceDevices;
use App\Support\AttendanceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Attendance → Fingerprint clocks: devices, their approval, USB uploads, and officers' device IDs. */
class AttendanceDeviceController extends Controller
{
    public function __construct(private AttendanceDevices $devices) {}

    public function index(Request $request): View
    {
        $this->allow($request);
        $devices = AttendanceDevice::with('office')->orderByRaw("case status when 'pending' then 0 when 'active' then 1 else 2 end")->orderBy('name')->get();
        $unknown = AttendancePunch::query()->whereNull('staff_record_id')
            ->selectRaw('pin, count(*) as n, max(punched_at) as last_at, min(attendance_device_id) as device_id')
            ->groupBy('pin')->orderByDesc('last_at')->limit(50)->get();

        return view('attendance.devices', [
            'devices' => $devices,
            'offices' => Department::where('type', 'area_office')->orderBy('name')->get(['id', 'name']),
            'unknown' => $unknown,
            'recent' => AttendancePunch::with(['device', 'staff'])->latest('punched_at')->limit(25)->get(),
            'withIds' => StaffRecord::whereNotNull('attendance_pin')->count(),
            'staffOptions' => StaffRecord::inService()->with('directorate')->orderBy('surname')->get()->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->displayName(),
                'detail' => trim($s->file_number.($s->attendance_pin ? ' · device ID '.$s->attendance_pin : '').($s->directorate ? ' · '.$s->directorate->abbreviation : '')),
            ])->values()->all(),
            'method' => Setting::get('attendance_clock_method', 'both'),
            'serverUrl' => rtrim(config('app.url'), '/'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request);
        $data = $this->validated($request, null);
        $device = new AttendanceDevice($data);
        $device->forceFill(['status' => 'active', 'approved_by' => $request->user()->id, 'approved_at' => now()])->save();
        $this->log($request, $device, 'registered', 'Registered fingerprint clock '.$device->name);

        return back()->with('status', $device->name.' registered. Set the e-Office address on the device (see below), or upload its USB file.');
    }

    public function update(Request $request, AttendanceDevice $device): RedirectResponse
    {
        $this->allow($request);
        $device->fill($this->validated($request, $device));
        $action = $request->input('action');
        if ($action === 'approve' || $action === 'enable') {
            $device->forceFill(['status' => 'active', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'last_problem' => null]);
        } elseif ($action === 'disable') {
            $device->status = 'disabled';
        }
        $device->save();
        $this->log($request, $device, $action ?: 'updated', ($action === 'approve' ? 'Approved' : ($action === 'disable' ? 'Switched off' : 'Updated')).' fingerprint clock '.$device->name);

        return back()->with('status', $device->name.': '.match ($action) {
            'approve' => 'approved. Its clock-ins are accepted from now on; it sends what it kept within a minute or two.',
            'disable' => 'switched off. Nothing it sends is accepted.', 'enable' => 'switched on again.', default => 'saved.',
        });
    }

    public function upload(Request $request, AttendanceDevice $device): RedirectResponse
    {
        $this->allow($request);
        $request->validate(['file' => ['required', 'file', 'max:10240', 'extensions:txt,dat,csv']], [
            'file.extensions' => 'Upload the attendance file from the device (.dat) or a CSV export.',
        ]);
        $content = (string) file_get_contents($request->file('file')->getRealPath());
        if (str_contains($content, "\0")) {
            return back()->withErrors(['file' => 'That is not a text file. Upload the attendance file from the device (.dat) or a CSV export.']);
        }
        $result = $this->devices->upload($device, $content, $request->user());

        return back()->with('status', $device->name.': '.$result['stored'].' new clock-in(s) brought in'
            .($result['repeated'] ? ', '.$result['repeated'].' already here' : '')
            .($result['unknown'] ? ', '.$result['unknown'].' with a device ID no officer has (see below)' : '')
            .($result['refused'] ? ', '.$result['refused'].' line(s) not readable' : '').'.');
    }

    public function assign(Request $request): RedirectResponse
    {
        $this->allow($request);
        $data = $request->validate([
            'staff_record_id' => ['required', 'integer', 'exists:staff_records,id'],
            'pin' => ['nullable', 'string', 'max:30'],
        ]);
        $staff = StaffRecord::findOrFail($data['staff_record_id']);
        $n = $this->devices->assign($staff, $data['pin'] ?? null, $request->user());

        return back()->with('status', $staff->displayName().': '.($staff->attendance_pin ? 'device ID '.$staff->attendance_pin : 'device ID removed (the file number is used)')
            .($n ? '; '.$n.' earlier clock-in(s) brought onto their days' : '').'.');
    }

    private function validated(Request $request, ?AttendanceDevice $device): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'serial_number' => [$device ? 'nullable' : 'required', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]{4,60}$/', Rule::unique('attendance_devices', 'serial_number')->ignore($device)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('type', 'area_office')],
            'location' => ['nullable', 'string', 'max:150'],
            'allowed_ips' => ['nullable', 'string', 'max:500', 'regex:/^[0-9A-Fa-f:.\/\s,]*$/'],
        ], ['serial_number.regex' => 'The serial number is printed on the device (System → Device info), letters and figures only.']);
        if ($device) {
            unset($data['serial_number']); // the device names itself; not changed here
        } else {
            $data['serial_number'] = strtoupper($data['serial_number']);
        }

        return $data;
    }

    private function allow(Request $request): void
    {
        abort_unless(AttendanceAccess::managesDevices($request->user()), 403);
    }

    private function log(Request $request, AttendanceDevice $device, string $event, string $text): void
    {
        activity('attendance')->causedBy($request->user())->performedOn($device)->event($event)->log($text);
    }
}
