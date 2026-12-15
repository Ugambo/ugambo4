<?php

namespace App\Enums;

/** A monthly return of non-tax revenue from an MDA. */
enum NtrReturnStatus: string
{
    case Received = 'received';
    case Queried = 'queried';
    case Accepted = 'accepted';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received: to check',
            self::Queried => 'Queried',
            self::Accepted => 'Accepted',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Received => 'bg-gold-100 text-gold-900',
            self::Queried => 'bg-red-100 text-red-800',
            self::Accepted => 'bg-brand-100 text-brand-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
