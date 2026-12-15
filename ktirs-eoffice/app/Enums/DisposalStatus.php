<?php

namespace App\Enums;

enum DisposalStatus: string
{
    case Proposed = 'proposed';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Destroyed = 'destroyed';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => 'Waiting for approval',
            self::Approved => 'Approved: to be destroyed',
            self::Rejected => 'Not approved',
            self::Destroyed => 'Destroyed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Proposed => 'bg-gold-100 text-gold-800',
            self::Approved => 'bg-brand-100 text-brand-800',
            self::Rejected => 'bg-gray-200 text-gray-700',
            self::Destroyed => 'bg-red-100 text-red-800',
        };
    }
}
