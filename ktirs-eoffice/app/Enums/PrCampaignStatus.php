<?php

namespace App\Enums;

/** A publicity campaign. */
enum PrCampaignStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Returned = 'returned';
    case Approved = 'approved';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Waiting for approval',
            self::Returned => 'Returned for changes',
            self::Approved => 'Approved: running',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-100 text-gray-700',
            self::Submitted => 'bg-gold-100 text-gold-900',
            self::Returned => 'bg-orange-100 text-orange-800',
            self::Approved => 'bg-sky-100 text-sky-800',
            self::Completed => 'bg-brand-100 text-brand-800',
            self::Cancelled => 'bg-gray-200 text-gray-600',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
