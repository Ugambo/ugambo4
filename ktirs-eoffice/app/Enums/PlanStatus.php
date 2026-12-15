<?php

namespace App\Enums;

/** The Service's annual plan. */
enum PlanStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Returned = 'returned';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'With the Executive Chairman',
            self::Returned => 'Returned for changes',
            self::Approved => 'Approved',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-200 text-gray-700',
            self::Submitted => 'bg-gold-100 text-gold-900',
            self::Returned => 'bg-red-100 text-red-800',
            self::Approved => 'bg-brand-100 text-brand-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
