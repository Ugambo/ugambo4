<?php

namespace App\Enums;

/** Where an assessment stands. */
enum AssessmentStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Objected = 'objected';
    case Revised = 'revised';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Issued => 'Issued',
            self::Objected => 'Under objection',
            self::Revised => 'Revised',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-100 text-gray-700',
            self::Issued => 'bg-brand-100 text-brand-800',
            self::Objected => 'bg-orange-100 text-orange-800',
            self::Revised => 'bg-gold-100 text-gold-900',
            self::Withdrawn => 'bg-gray-100 text-gray-500',
        };
    }

    /** Counts towards what the taxpayer owes. */
    public function isStanding(): bool
    {
        return in_array($this, [self::Issued, self::Objected], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
