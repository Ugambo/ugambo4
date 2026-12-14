<?php

namespace App\Enums;

/** The reporting officer's view on promotion. */
enum Promotability: string
{
    case Ready = 'ready';
    case NotYet = 'not_yet';
    case NotReady = 'not_ready';

    public function label(): string
    {
        return match ($this) {
            self::Ready => 'Fit for promotion now',
            self::NotYet => 'Likely to be fit in a year or two',
            self::NotReady => 'Not fit for promotion',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $p) => [$p->value => $p->label()])->all();
    }
}
