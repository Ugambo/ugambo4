<?php

namespace App\Enums;

/** What HR decided on an exception. */
enum AttendanceResolution: string
{
    case Excused = 'excused';
    case OutsideDuty = 'outside_duty';
    case Leave = 'leave';
    case Warned = 'warned';
    case Query = 'query';
    case NoAction = 'no_action';

    public function label(): string
    {
        return match ($this) {
            self::Excused => 'Excused: reason accepted',
            self::OutsideDuty => 'Was on official duty',
            self::Leave => 'Counted as a day of annual leave',
            self::Warned => 'Warned',
            self::Query => 'Referred for a query',
            self::NoAction => 'Noted, no action',
        };
    }

    /** Does this clear the day (the officer is not held absent or late)? */
    public function clears(): bool
    {
        return in_array($this, [self::Excused, self::OutsideDuty, self::Leave], true);
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
