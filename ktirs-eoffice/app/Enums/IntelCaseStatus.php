<?php

namespace App\Enums;

enum IntelCaseStatus: string
{
    case Open = 'open';
    case Investigating = 'investigating';
    case Review = 'review';
    case Shelved = 'shelved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Opened',
            self::Investigating => 'Under investigation',
            self::Review => 'For review',
            self::Shelved => 'Shelved',
            self::Closed => 'Closed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-sky-100 text-sky-800',
            self::Investigating => 'bg-gold-100 text-gold-900',
            self::Review => 'bg-violet-100 text-violet-800',
            self::Shelved => 'bg-gray-100 text-gray-600',
            self::Closed => 'bg-gray-200 text-gray-700',
        };
    }

    /** Work can be added (evidence, reports, findings) while the case is live. */
    public function isLive(): bool
    {
        return in_array($this, [self::Open, self::Investigating, self::Review], true);
    }
}
