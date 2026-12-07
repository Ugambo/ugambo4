<?php

namespace App\Enums;

/** What a compliance visit found. */
enum EnforcementFinding: string
{
    case Unregistered = 'unregistered';
    case NotFiling = 'not_filing';
    case Underpaying = 'underpaying';
    case NotRemitting = 'not_remitting';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Unregistered => 'Not registered for tax',
            self::NotFiling => 'Not filing returns',
            self::Underpaying => 'Underpaying',
            self::NotRemitting => 'Deducting but not remitting (PAYE/WHT)',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
