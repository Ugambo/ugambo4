<?php

namespace App\Enums;

/** The state a fixed asset is in, as last seen. */
enum AssetCondition: string
{
    case Good = 'good';
    case Fair = 'fair';
    case Poor = 'poor';
    case Unserviceable = 'unserviceable';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Good',
            self::Fair => 'Fair',
            self::Poor => 'Poor',
            self::Unserviceable => 'Unserviceable',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Good => 'bg-brand-100 text-brand-800',
            self::Fair => 'bg-blue-100 text-blue-800',
            self::Poor => 'bg-gold-100 text-gold-900',
            self::Unserviceable => 'bg-red-100 text-red-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
