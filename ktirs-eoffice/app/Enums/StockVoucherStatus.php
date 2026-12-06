<?php

namespace App\Enums;

enum StockVoucherStatus: string
{
    case Pending = 'pending';
    case Posted = 'posted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for approval',
            self::Posted => 'Posted',
            self::Rejected => 'Not approved',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-gold-100 text-gold-900',
            self::Posted => 'bg-brand-100 text-brand-800',
            self::Rejected => 'bg-red-100 text-red-800',
        };
    }
}
