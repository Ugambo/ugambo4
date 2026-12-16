<?php

namespace Database\Seeders;

use App\Models\AttendanceDay;
use App\Models\AttendanceDevice;
use App\Models\Department;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\Hr\AttendanceDevices;
use Illuminate\Database\Seeder;

/**
 * Sample fingerprint clocks: the headquarters gate and the Funtua area office in use, a new device waiting for
 * approval. The last working day's clock-ins of some DEMO officers came from the headquarters clock, two officers
 * have device IDs, and one device ID belongs to nobody yet. Serial numbers and addresses are made up.
 */
class DemoAttendanceDeviceSeeder extends Seeder
{
    public function run(AttendanceDevices $devices): void
    {
        $hr = User::where('staff_id', 'DEMO-0030')->first();
        $ict = User::where('staff_id', 'DEMO-0052')->first() ?? $hr;
        $lastDay = AttendanceDay::whereDate('work_date', '<', today()->toDateString())->max('work_date');
        if (AttendanceDevice::exists() || ! $hr || ! $lastDay) {
            return;
        }
        $lastDay = substr((string) $lastDay, 0, 10);
        $funtua = Department::where('type', 'area_office')->where('name', 'like', '%Funtua%')->first();
        $make = function (array $attrs, string $status) use ($ict) {
            $device = new AttendanceDevice($attrs);
            $device->forceFill(['status' => $status, 'firmware' => 'push 2.4.1', 'last_seen_at' => now()->subMinutes(1), 'last_ip' => '10.0.0.2']
                + ($status === 'active' ? ['approved_by' => $ict?->id, 'approved_at' => now()->subDays(14)] : []))->save();

            return $device;
        };
        $hq = $make(['name' => 'HQ main gate', 'serial_number' => 'DEMO0000HQ01', 'location' => 'Main gate, reception'], 'active');
        if ($funtua) {
            $make(['name' => 'Funtua gate', 'serial_number' => 'DEMO0000FT01', 'department_id' => $funtua->id, 'location' => 'Entrance'], 'active');
        }
        $make(['name' => 'New device DEMO0000HQ02', 'serial_number' => 'DEMO0000HQ02'], 'pending');

        // Device IDs for two officers (others are matched by file number)
        $devices->assign(StaffRecord::where('file_number', 'DEMO-0011')->firstOrFail(), '11', $hr);
        if ($s = StaffRecord::where('file_number', 'DEMO-0030')->first()) {
            $devices->assign($s, '30', $hr);
        }

        // The last working day at headquarters came from the clock: the same times as recorded
        $rows = [];
        $days = AttendanceDay::with('staff')->whereDate('work_date', $lastDay)->whereNotNull('clock_in_at')->whereNull('recorded_by')
            ->whereHas('staff', fn ($q) => $q->where('file_number', 'like', 'DEMO-%'))->orderBy('id')->limit(12)->get();
        foreach ($days as $day) {
            $pin = $day->staff->attendance_pin ?? $day->staff->file_number;
            $rows[] = ['pin' => $pin, 'time' => $day->clock_in_at->toDateTimeString(), 'state' => 0, 'verify' => 1];
            if ($day->clock_out_at) {
                $rows[] = ['pin' => $pin, 'time' => $day->clock_out_at->toDateTimeString(), 'state' => 1, 'verify' => 1];
            }
        }
        // A device ID no officer has yet (a new officer enrolled before HR gave the ID)
        $rows[] = ['pin' => '205', 'time' => $lastDay.' 07:48:00', 'state' => 0, 'verify' => 1];
        $rows[] = ['pin' => '205', 'time' => $lastDay.' 16:10:00', 'state' => 1, 'verify' => 1];
        $devices->store($hq, $rows, 'push');
    }
}
