<?php

namespace App\Enums;

/** A press release from draft to issue. */
enum PressReleaseStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Returned = 'returned';
    case Approved = 'approved';
    case Issued = 'issued';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Waiting for approval',
            self::Returned => 'Returned for changes',
            self::Approved => 'Approved: to issue',
            self::Issued => 'Issued',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-100 text-gray-700',
            self::Submitted => 'bg-gold-100 text-gold-900',
            self::Returned => 'bg-orange-100 text-orange-800',
            self::Approved => 'bg-sky-100 text-sky-800',
            self::Issued => 'bg-brand-100 text-brand-800',
            self::Withdrawn => 'bg-red-100 text-red-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
