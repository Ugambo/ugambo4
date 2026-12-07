<?php

namespace App\Enums;

/** Whether a vehicle is still on the register. */
enum VehicleStatus: string
{
    case Active = 'active';
    case TransferredOut = 'transferred_out';
    case Scrapped = 'scrapped';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::TransferredOut => 'Transferred out of the state',
            self::Scrapped => 'Scrapped / written off',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Active => 'bg-brand-100 text-brand-800',
            self::TransferredOut => 'bg-gray-100 text-gray-700',
            self::Scrapped => 'bg-gray-100 text-gray-700',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
