<?php

namespace App\Enums;

/** Where a number plate is. */
enum PlateStatus: string
{
    case InStock = 'in_stock';
    case Issued = 'issued';
    case Damaged = 'damaged';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::InStock => 'In stock',
            self::Issued => 'Issued',
            self::Damaged => 'Damaged',
            self::Lost => 'Lost',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::InStock => 'bg-brand-100 text-brand-800',
            self::Issued => 'bg-gray-100 text-gray-700',
            self::Damaged => 'bg-orange-100 text-orange-800',
            self::Lost => 'bg-red-100 text-red-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
