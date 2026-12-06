<?php

namespace App\Enums;

/** A change to a budget line during the year. */
enum BudgetAdjustmentKind: string
{
    case Supplementary = 'supplementary';
    case Reduction = 'reduction';
    case VirementIn = 'virement_in';
    case VirementOut = 'virement_out';

    public function label(): string
    {
        return match ($this) {
            self::Supplementary => 'Supplementary budget',
            self::Reduction => 'Reduction',
            self::VirementIn => 'Virement in',
            self::VirementOut => 'Virement out',
        };
    }

    /** Whether it adds to the line (the amount is stored with its sign either way). */
    public function adds(): bool
    {
        return in_array($this, [self::Supplementary, self::VirementIn], true);
    }
}
