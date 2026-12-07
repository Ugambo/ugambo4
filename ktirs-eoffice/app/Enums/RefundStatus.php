<?php

namespace App\Enums;

/** Where a refund claim stands. */
enum RefundStatus: string
{
    case Received = 'received';
    case Recommended = 'recommended';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::Recommended => 'Recommended',
            self::Approved => 'Approved — to pay',
            self::Rejected => 'Rejected',
            self::Paid => 'Paid',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Received => 'bg-blue-100 text-blue-800',
            self::Recommended => 'bg-gold-100 text-gold-900',
            self::Approved => 'bg-orange-100 text-orange-800',
            self::Rejected => 'bg-red-100 text-red-800',
            self::Paid => 'bg-brand-100 text-brand-800',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Received, self::Recommended, self::Approved], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
