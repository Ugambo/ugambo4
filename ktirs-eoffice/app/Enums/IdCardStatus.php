<?php

namespace App\Enums;

enum IdCardStatus: string
{
    case Requested = 'requested';
    case Declined = 'declined';
    case Approved = 'approved';
    case Printed = 'printed';
    case Issued = 'issued';
    case Returned = 'returned';
    case Lost = 'lost';
    case Withdrawn = 'withdrawn';
    case Replaced = 'replaced';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Asked for: HR to approve',
            self::Declined => 'Not approved',
            self::Approved => 'Approved: to print',
            self::Printed => 'Printed: to collect',
            self::Issued => 'In use',
            self::Returned => 'Returned',
            self::Lost => 'Reported lost',
            self::Withdrawn => 'Withdrawn',
            self::Replaced => 'Replaced',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Requested => 'bg-gold-100 text-gold-900',
            self::Approved, self::Printed => 'bg-sky-100 text-sky-800',
            self::Issued => 'bg-brand-100 text-brand-800',
            self::Lost => 'bg-red-100 text-red-800',
            default => 'bg-gray-200 text-gray-600',
        };
    }

    /** Is the card still being made (not yet with the officer)? */
    public function isPending(): bool
    {
        return in_array($this, [self::Requested, self::Approved, self::Printed], true);
    }

    /** Has the card stopped being valid for good? */
    public function hasEnded(): bool
    {
        return in_array($this, [self::Declined, self::Returned, self::Lost, self::Withdrawn, self::Replaced], true);
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
