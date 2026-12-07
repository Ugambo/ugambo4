<?php

namespace App\Enums;

/** Kinds of agreement on the register. */
enum AgreementKind: string
{
    case Supply = 'supply';
    case Works = 'works';
    case Services = 'services';
    case Collection = 'collection';
    case Bank = 'bank';
    case Mou = 'mou';
    case Lease = 'lease';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Supply => 'Supply of goods',
            self::Works => 'Works',
            self::Services => 'Services or consultancy',
            self::Collection => 'Revenue collection or consultant agreement',
            self::Bank => 'Collecting bank agreement',
            self::Mou => 'Memorandum of understanding',
            self::Lease => 'Lease or tenancy',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
