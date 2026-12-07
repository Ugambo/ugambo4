<?php

namespace App\Enums;

/** The kind of taxpayer. */
enum TaxpayerType: string
{
    case Individual = 'individual';
    case Business = 'business';
    case Employer = 'employer';
    case Mda = 'mda';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'Individual',
            self::Business => 'Business / company',
            self::Employer => 'Employer (PAYE)',
            self::Mda => 'Government MDA',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
