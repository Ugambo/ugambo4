<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonInterface;

/** Counts working days (Monday–Friday, minus public holidays listed in Settings). */
final class WorkingDays
{
    /** Whole working days elapsed after $from up to $to (same day = 0). */
    public static function between(CarbonInterface $from, CarbonInterface $to): int
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();
        if ($end->lte($start)) {
            return 0;
        }

        $holidays = self::holidays();
        $days = 0;
        for ($d = $start->copy()->addDay(); $d->lte($end); $d = $d->addDay()) {
            if (! $d->isWeekend() && ! isset($holidays[$d->toDateString()])) {
                $days++;
            }
        }

        return $days;
    }

    /**
     * Working days elapsed from $from to $to, counting part days: only the time
     * that falls on working days counts (a memo handled the same morning is
     * about 0.1 days). Used for turnaround averages.
     */
    public static function elapsed(CarbonInterface $from, CarbonInterface $to): float
    {
        if ($to->lte($from)) {
            return 0.0;
        }
        $holidays = self::holidays();
        $seconds = 0;
        for ($day = $from->copy()->startOfDay(); $day->lt($to); $day = $day->copy()->addDay()) {
            if ($day->isWeekend() || isset($holidays[$day->toDateString()])) {
                continue;
            }
            $start = $from->gt($day) ? $from : $day;
            $nextDay = $day->copy()->addDay();
            $end = $to->lt($nextDay) ? $to : $nextDay;
            $seconds += max(0, $end->getTimestamp() - $start->getTimestamp());
        }

        return round($seconds / 86400, 2);
    }

    /**
     * Start of the day before which something must have arrived to be more
     * than $sla working days old at $now: held_since < cutoff ⇔ between() > $sla.
     */
    public static function overdueCutoff(int $sla, ?CarbonInterface $now = null): CarbonInterface
    {
        $holidays = self::holidays();
        $d = ($now ?? now())->copy()->startOfDay();
        $count = 0;
        for ($guard = 0; $guard < 3660; $guard++) {
            if (! $d->isWeekend() && ! isset($holidays[$d->toDateString()])) {
                $count++;
                if ($count > $sla) {
                    return $d;
                }
            }
            $d = $d->subDay();
        }

        return $d;
    }

    /** The date $days working days after $from (a deadline counted in working days). */
    public static function add(CarbonInterface $from, int $days): CarbonInterface
    {
        $holidays = self::holidays();
        $d = $from->copy()->startOfDay();
        for ($n = 0, $guard = 0; $n < $days && $guard < 3660; $guard++) {
            $d = $d->addDay();
            if (! $d->isWeekend() && ! isset($holidays[$d->toDateString()])) {
                $n++;
            }
        }

        return $d;
    }

    /** A weekday that is not a public holiday. */
    public static function isWorkingDay(CarbonInterface $day): bool
    {
        return ! $day->isWeekend() && ! isset(self::holidays()[$day->toDateString()]);
    }

    /** @return array<string,bool> */
    private static function holidays(): array
    {
        static $cache = [];
        $raw = (string) Setting::get('public_holidays', '');
        if (! isset($cache[$raw])) {
            $cache[$raw] = [];
            foreach (preg_split('/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) as $date) {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    $cache[$raw][$date] = true;
                }
            }
        }

        return $cache[$raw];
    }
}
