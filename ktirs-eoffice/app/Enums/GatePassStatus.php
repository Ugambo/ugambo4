<?php

namespace App\Enums;

/** A pass for property leaving the premises. */
enum GatePassStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Declined = 'declined';
    case Out = 'out';
    case Returned = 'returned';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Waiting for approval',
            self::Approved => 'Approved: may leave',
            self::Declined => 'Not approved',
            self::Out => 'Out: to come back',
            self::Returned => 'Returned',
            self::Closed => 'Gone out (not to return)',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Requested => 'bg-gold-100 text-gold-900',
            self::Approved => 'bg-sky-100 text-sky-800',
            self::Declined => 'bg-gray-200 text-gray-600',
            self::Out => 'bg-orange-100 text-orange-800',
            self::Returned => 'bg-brand-100 text-brand-800',
            self::Closed => 'bg-brand-100 text-brand-800',
            self::Cancelled => 'bg-gray-200 text-gray-600',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
