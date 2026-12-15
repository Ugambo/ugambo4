<?php

namespace Database\Seeders;

use App\Enums\AttendanceResolution;
use App\Models\AttendanceDay;
use App\Models\AttendanceException;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\Hr\AttendanceService;
use App\Support\AttendanceAccess;
use App\Support\WorkingDays;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Two weeks of sample attendance for the DEMO officers: clock-ins mostly on time, some late, a few leaving
 * early, a few absences (each day closed as it would be after hours); some explained and decided by HR, some
 * waiting. Official duty outside the office: one confirmed, one waiting for the head. Everything is fictitious.
 */
class DemoAttendanceSeeder extends Seeder
{
    public function run(AttendanceService $attendance): void
    {
        $hr = User::where('staff_id', 'DEMO-0030')->first();
        $officer = StaffRecord::where('file_number', 'DEMO-0011')->first();
        if (AttendanceDay::exists() || ! $hr || ! $officer) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $previous = Carbon::getTestNow();
        $real = Carbon::now();

        // The ten working days before today
        $days = [];
        for ($d = today()->subDay(); count($days) < 10; $d = $d->copy()->subDay()) {
            if (WorkingDays::isWorkingDay($d)) {
                array_unshift($days, $d->copy());
            }
        }
        Setting::put('attendance_starts_on', $days[0]->toDateString());
        $staff = AttendanceAccess::clockingStaff()->where('file_number', 'like', 'DEMO-%')->with('user')->orderBy('file_number')->get();

        try {
            foreach ($days as $n => $day) {
                // Official duty outside, confirmed by the head, on the fourth day
                if ($n === 3 && ($head = AttendanceAccess::confirmerFor($officer))) {
                    Carbon::setTestNow($day->copy()->setTime(7, 30));
                    $attendance->askOutsideDuty($officer, ['starts_on' => $day->toDateString(), 'ends_on' => $day->toDateString(),
                        'place' => 'Funtua area office', 'reason' => 'Revenue drive with the area office'], $head);
                }
                foreach ($staff as $i => $s) {
                    $h = crc32($s->file_number.'|'.$day->toDateString()) % 100;
                    if ($h < 5 || ($n === 3 && $s->is($officer))) {
                        continue; // absent (or away on duty)
                    }
                    $in = $h < 18 ? $day->copy()->setTime(8, 16 + ($h * 3) % 50) : $day->copy()->setTime(7, 25 + ($h * 7) % 49);
                    Carbon::setTestNow($in);
                    $attendance->clockIn($s->user, '10.0.0.'.(10 + $i % 200));
                    if ($n === count($days) - 1 && $h % 17 === 0) {
                        continue; // forgot to clock out
                    }
                    $out = $h > 95 ? $day->copy()->setTime(15, 5 + $h % 30) : $day->copy()->setTime(16, ($h * 11) % 45);
                    Carbon::setTestNow($out);
                    $attendance->clockOut($s->user, '10.0.0.'.(10 + $i % 200));
                }
                Carbon::setTestNow($day->copy()->setTime(17, 35));
                $attendance->closeDay($day);
            }

            // Explanations for most exceptions; HR decides on the older ones
            Carbon::setTestNow($real);
            $reasons = ['Traffic on the Kano road after an accident.', 'My child was ill and I took her to the clinic.', 'Fuel queue on the way.',
                'I was called to the bank for the office account.', 'The power was off at home and I overslept.', 'Rain flooded the road at Kofar Kaura.'];
            foreach (AttendanceException::with('staff.user')->orderBy('work_date')->orderBy('id')->get() as $k => $ex) {
                if ($k % 4 === 3 || ! $ex->staff?->user) {
                    continue; // not explained yet
                }
                $attendance->explain($ex, $reasons[$k % count($reasons)], $ex->staff->user);
                if ($ex->work_date->lt($days[6]) && $ex->staff->user_id !== $hr->id) {
                    $resolution = match ($k % 5) {
                        0, 1 => AttendanceResolution::Excused,
                        2 => AttendanceResolution::Warned,
                        3 => $ex->kind->value === 'absent' ? AttendanceResolution::Leave : AttendanceResolution::NoAction,
                        default => AttendanceResolution::NoAction,
                    };
                    $attendance->resolve($ex, $resolution, $resolution === AttendanceResolution::Warned ? 'Second time this month. Please plan to be early.' : null, $hr);
                }
            }

            // Official duty waiting for the head
            $attendance->askOutsideDuty($officer, ['starts_on' => today()->toDateString(), 'ends_on' => WorkingDays::add(today(), 1)->toDateString(),
                'place' => 'Daura area office', 'reason' => 'Field visit for the tax audit of a hotel'], $officer->user);
        } finally {
            Carbon::setTestNow($previous);
        }
    }
}
