<?php

namespace App\Enums;

enum StaffStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Retired = 'retired';
    case Resigned = 'resigned';
    case Dismissed = 'dismissed';
    case Deceased = 'deceased';
    case TransferredOut = 'transferred_out';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'In service',
            self::Suspended => 'Suspended',
            self::Retired => 'Retired',
            self::Resigned => 'Resigned',
            self::Dismissed => 'Dismissed / terminated',
            self::Deceased => 'Deceased',
            self::TransferredOut => 'Transferred out',
        };
    }

    /** May the person sign in? Only staff in service. */
    public function allowsLogin(): bool
    {
        return $this === self::Active;
    }

    /** Has the person left the service for good (as opposed to a suspension)? */
    public function hasLeft(): bool
    {
        return ! in_array($this, [self::Active, self::Suspended], true);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Active => 'bg-brand-100 text-brand-800',
            self::Suspended => 'bg-gold-200 text-gold-900',
            self::Deceased => 'bg-gray-800 text-white',
            default => 'bg-gray-200 text-gray-700',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
