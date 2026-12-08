<?php

namespace App\Enums;

/**
 * Where an application for a tax clearance certificate stands. The certificate itself is issued on the
 * separate platform: "Issued" means its number has been recorded here.
 */
enum TccStatus: string
{
    case Received = 'received';
    case UnderReview = 'under_review';
    case Query = 'query';
    case Recommended = 'recommended';
    case Approved = 'approved';
    case Issued = 'issued';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::UnderReview => 'Under review',
            self::Query => 'Queried to taxpayer',
            self::Recommended => 'With the Director',
            self::Approved => 'Approved: to issue on the platform',
            self::Issued => 'Issued',
            self::Refused => 'Refused',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Received, self::UnderReview => 'bg-blue-100 text-blue-800',
            self::Query => 'bg-orange-100 text-orange-800',
            self::Recommended, self::Approved => 'bg-gold-100 text-gold-900',
            self::Issued => 'bg-brand-100 text-brand-800',
            self::Refused => 'bg-red-100 text-red-800',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** Still being assessed: the years, adjustments and checks can change. */
    public function inReview(): bool
    {
        return in_array($this, [self::Received, self::UnderReview, self::Query], true);
    }

    /** @return self[] */
    public static function open(): array
    {
        return [self::Received, self::UnderReview, self::Query, self::Recommended, self::Approved];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
