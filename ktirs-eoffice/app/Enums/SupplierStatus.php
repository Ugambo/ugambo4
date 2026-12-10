<?php

namespace App\Enums;

/** Whether the Service buys from a supplier. */
enum SupplierStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Blacklisted = 'blacklisted';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Suspended => 'Suspended',
            self::Blacklisted => 'Blacklisted',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Active => 'bg-brand-100 text-brand-800',
            self::Suspended => 'bg-gold-100 text-gold-900',
            self::Blacklisted => 'bg-red-100 text-red-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
