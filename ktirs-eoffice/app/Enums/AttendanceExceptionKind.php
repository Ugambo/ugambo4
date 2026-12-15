<?php

namespace App\Enums;

enum AttendanceExceptionKind: string
{
    case Late = 'late';
    case Early = 'early';
    case Absent = 'absent';
    case NoClockOut = 'no_clock_out';

    public function label(): string
    {
        return match ($this) {
            self::Late => 'Late arrival',
            self::Early => 'Left early',
            self::Absent => 'Absent',
            self::NoClockOut => 'Did not clock out',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
