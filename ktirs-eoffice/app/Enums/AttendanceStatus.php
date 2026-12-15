<?php

namespace App\Enums;

/** How a working day stands for an officer. */
enum AttendanceStatus: string
{
    case Present = 'present';
    case Late = 'late';
    case Absent = 'absent';
    case OnLeave = 'on_leave';
    case OutsideDuty = 'outside_duty';
    case Excused = 'excused';

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Present',
            self::Late => 'Late',
            self::Absent => 'Absent',
            self::OnLeave => 'On leave',
            self::OutsideDuty => 'Official duty outside',
            self::Excused => 'Absence excused',
        };
    }

    /** The letter in the monthly register. */
    public function code(): string
    {
        return match ($this) {
            self::Present => 'P',
            self::Late => 'L',
            self::Absent => 'A',
            self::OnLeave => 'LV',
            self::OutsideDuty => 'OD',
            self::Excused => 'E',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Present => 'bg-brand-100 text-brand-800',
            self::Late => 'bg-gold-100 text-gold-900',
            self::Absent => 'bg-red-100 text-red-800',
            self::OnLeave => 'bg-sky-100 text-sky-800',
            self::OutsideDuty => 'bg-violet-100 text-violet-800',
            self::Excused => 'bg-gray-200 text-gray-700',
        };
    }

    /** Counted as at work (in the office or away on duty). */
    public function atWork(): bool
    {
        return in_array($this, [self::Present, self::Late, self::OutsideDuty], true);
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
