<?php

namespace App\Enums;

/**
 * Official ranks, ordered from top (level 1) to bottom (level 5).
 * A lower level number means a more senior rank.
 */
enum Rank: string
{
    case ExecutiveChairman = 'ec';
    case ExecutiveDirector = 'ed';
    case Director = 'director';
    case HeadOfDepartment = 'hod';
    case Staff = 'staff';

    public function level(): int
    {
        return match ($this) {
            self::ExecutiveChairman => 1,
            self::ExecutiveDirector => 2,
            self::Director => 3,
            self::HeadOfDepartment => 4,
            self::Staff => 5,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ExecutiveChairman => 'Executive Chairman',
            self::ExecutiveDirector => 'Executive Director',
            self::Director => 'Director',
            self::HeadOfDepartment => 'Head of Unit / Area Revenue Controller',
            self::Staff => 'Staff/Officer',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::ExecutiveChairman => 'EC',
            self::ExecutiveDirector => 'ED',
            self::Director => 'Director',
            self::HeadOfDepartment => 'Head of Unit',
            self::Staff => 'Staff',
        };
    }

    /** True when this rank is senior to (above) the other rank. */
    public function isAbove(self $other): bool
    {
        return $this->level() < $other->level();
    }

    /** Only Director and above may approve. */
    public function canApprove(): bool
    {
        return $this->level() <= self::Director->level();
    }

    /** Ranks that may (optionally) turn on two-factor sign-in. */
    public function eligibleForTwoFactor(): bool
    {
        return $this->level() <= self::Director->level();
    }

    /** @return array<string,string> value => label, top to bottom */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }
}
