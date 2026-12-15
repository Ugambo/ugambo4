<?php

namespace App\Enums;

/** Why property leaves the premises. */
enum GatePassReason: string
{
    case Repair = 'repair';
    case OfficialUse = 'official_use';
    case Loan = 'loan';
    case Disposal = 'disposal';
    case Personal = 'personal';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Repair => 'Repair or servicing',
            self::OfficialUse => 'Official use outside the office',
            self::Loan => 'Loan to another office or agency',
            self::Disposal => 'Approved disposal or sale',
            self::Personal => 'Personal property of the officer',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
