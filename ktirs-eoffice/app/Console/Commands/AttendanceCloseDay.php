<?php

namespace App\Console\Commands;

use App\Services\Hr\AttendanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * After working hours: marks officers who did not clock in as on leave, away on official duty or absent, and
 * raises the exceptions of the day (absent, no clock-out). Run again for a day that was missed with --date.
 */
class AttendanceCloseDay extends Command
{
    protected $signature = 'attendance:close-day {--date= : The day to close (Y-m-d); today by default}';

    protected $description = 'Close a working day: mark absences, leave and outside duty, and raise exceptions';

    public function handle(AttendanceService $attendance): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date')) : today();
        if ($date->isFuture() && ! $date->isToday()) {
            $this->error('A day in the future cannot be closed.');

            return self::FAILURE;
        }
        $n = $attendance->closeDay($date);
        $this->info(sprintf('%s: %d absent, %d on leave, %d on duty outside, %d exceptions raised.', $date->toDateString(), $n['absent'], $n['on_leave'], $n['outside'], $n['exceptions']));

        return self::SUCCESS;
    }
}
