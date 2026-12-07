<?php

namespace App\Enums;

/** Where a fleet vehicle stands. Disposed vehicles stay on the register for the record. */
enum FleetStatus: string
{
    case Active = 'active';
    case UnderRepair = 'under_repair';
    case Grounded = 'grounded';
    case Disposed = 'disposed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'On the road',
            self::UnderRepair => 'In the workshop',
            self::Grounded => 'Grounded',
            self::Disposed => 'Disposed of',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Active => 'bg-brand-100 text-brand-800',
            self::UnderRepair => 'bg-blue-100 text-blue-800',
            self::Grounded => 'bg-gold-100 text-gold-900',
            self::Disposed => 'bg-red-100 text-red-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
