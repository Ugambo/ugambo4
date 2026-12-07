<?php

namespace App\Enums;

/** Where an audit plan stands. */
enum AuditPlanStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Being prepared',
            self::Submitted => 'With the Director for approval',
            self::Approved => 'Approved',
            self::Returned => 'Returned for changes',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-100 text-gray-700',
            self::Submitted => 'bg-gold-100 text-gold-900',
            self::Approved => 'bg-brand-100 text-brand-800',
            self::Returned => 'bg-red-100 text-red-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
