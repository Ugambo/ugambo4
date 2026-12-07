<?php

namespace App\Enums;

/** Whether a bank statement credit is matched to receipts. */
enum BankLineStatus: string
{
    case Unmatched = 'unmatched';
    case Matched = 'matched';
    case Excluded = 'excluded';

    public function label(): string
    {
        return match ($this) {
            self::Unmatched => 'Unmatched',
            self::Matched => 'Matched',
            self::Excluded => 'Not revenue',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Unmatched => 'bg-red-100 text-red-800',
            self::Matched => 'bg-brand-100 text-brand-800',
            self::Excluded => 'bg-gray-100 text-gray-700',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
