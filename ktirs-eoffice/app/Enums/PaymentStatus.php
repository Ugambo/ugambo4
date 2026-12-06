<?php

namespace App\Enums;

/** Where an approved payment voucher stands with Finance & Accounts. */
enum PaymentStatus: string
{
    case Awaiting = 'awaiting';
    case PartPaid = 'part_paid';
    case Paid = 'paid';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Awaiting => 'Waiting for payment',
            self::PartPaid => 'Part paid',
            self::Paid => 'Paid in full',
            self::Closed => 'Closed by Finance',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Awaiting => 'bg-gold-100 text-gold-900',
            self::PartPaid => 'bg-orange-100 text-orange-800',
            self::Paid => 'bg-brand-100 text-brand-800',
            self::Closed => 'bg-gray-100 text-gray-700',
        };
    }

    /** Still to be paid (counts as committed against the budget). */
    public function isOpen(): bool
    {
        return in_array($this, [self::Awaiting, self::PartPaid], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
