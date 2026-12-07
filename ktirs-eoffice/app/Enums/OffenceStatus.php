<?php

namespace App\Enums;

/** Where an offence ticket stands. */
enum OffenceStatus: string
{
    case Unpaid = 'unpaid';
    case Paid = 'paid';
    case Waived = 'waived';
    case Court = 'court';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Fine unpaid',
            self::Paid => 'Fine paid',
            self::Waived => 'Waived',
            self::Court => 'Charged to court',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Unpaid => 'bg-red-100 text-red-800',
            self::Paid => 'bg-brand-100 text-brand-800',
            self::Waived => 'bg-gray-100 text-gray-700',
            self::Court => 'bg-orange-100 text-orange-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
