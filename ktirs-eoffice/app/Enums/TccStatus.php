<?php

namespace App\Enums;

/** Where an application for a tax clearance certificate stands. */
enum TccStatus: string
{
    case Received = 'received';
    case UnderReview = 'under_review';
    case Query = 'query';
    case Recommended = 'recommended';
    case Issued = 'issued';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::UnderReview => 'Under review',
            self::Query => 'Queried to taxpayer',
            self::Recommended => 'Recommended',
            self::Issued => 'Issued',
            self::Refused => 'Refused',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Received => 'bg-blue-100 text-blue-800',
            self::UnderReview => 'bg-blue-100 text-blue-800',
            self::Query => 'bg-orange-100 text-orange-800',
            self::Recommended => 'bg-gold-100 text-gold-900',
            self::Issued => 'bg-brand-100 text-brand-800',
            self::Refused => 'bg-red-100 text-red-800',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Received, self::UnderReview, self::Query, self::Recommended], true);
    }

    /** @return self[] */
    public static function open(): array
    {
        return [self::Received, self::UnderReview, self::Query, self::Recommended];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
