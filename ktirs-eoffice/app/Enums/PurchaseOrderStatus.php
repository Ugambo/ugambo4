<?php

namespace App\Enums;

/** Where a local purchase order or contract stands. */
enum PurchaseOrderStatus: string
{
    case Issued = 'issued';
    case PartDelivered = 'part_delivered';
    case Delivered = 'delivered';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Issued => 'Issued; awaiting delivery',
            self::PartDelivered => 'Part delivered',
            self::Delivered => 'Delivered in full',
            self::Completed => 'Completed and certified',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Issued => 'bg-gold-100 text-gold-900',
            self::PartDelivered => 'bg-blue-100 text-blue-800',
            self::Delivered, self::Completed => 'bg-brand-100 text-brand-800',
            self::Cancelled => 'bg-gray-100 text-gray-700',
        };
    }

    /** Still waiting for the supplier. */
    public function isOutstanding(): bool
    {
        return in_array($this, [self::Issued, self::PartDelivered], true);
    }

    /** Delivered or done: the supplier may be paid. */
    public function isFulfilled(): bool
    {
        return in_array($this, [self::Delivered, self::Completed], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
