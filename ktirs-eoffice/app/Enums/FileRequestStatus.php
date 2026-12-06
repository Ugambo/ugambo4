<?php

namespace App\Enums;

enum FileRequestStatus: string
{
    case Pending = 'pending';
    case Issued = 'issued';
    case Returned = 'returned';
    case Declined = 'declined';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for the custodian',
            self::Issued => 'Issued',
            self::Returned => 'Returned',
            self::Declined => 'Declined',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-gold-100 text-gold-900',
            self::Issued => 'bg-sky-100 text-sky-800',
            self::Returned => 'bg-brand-100 text-brand-800',
            self::Declined => 'bg-red-100 text-red-800',
            self::Cancelled => 'bg-gray-100 text-gray-700',
        };
    }
}
