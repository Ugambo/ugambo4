<?php

namespace App\Enums;

enum AppraisalCycleStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Not yet opened',
            self::Open => 'Open',
            self::Closed => 'Closed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-100 text-gray-700',
            self::Open => 'bg-brand-100 text-brand-800',
            self::Closed => 'bg-gray-200 text-gray-700',
        };
    }
}
