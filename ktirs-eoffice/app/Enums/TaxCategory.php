<?php

namespace App\Enums;

enum TaxCategory: string
{
    case Tax = 'tax';
    case Levy = 'levy';
    case RoadTaxes = 'road';
    case NonTax = 'non_tax';

    public function label(): string
    {
        return match ($this) {
            self::Tax => 'Tax',
            self::Levy => 'Levy',
            self::RoadTaxes => 'Road taxes',
            self::NonTax => 'Non-tax revenue',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
