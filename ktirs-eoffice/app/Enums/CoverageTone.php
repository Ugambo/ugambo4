<?php

namespace App\Enums;

/** How a story speaks of the Service. */
enum CoverageTone: string
{
    case Positive = 'positive';
    case Neutral = 'neutral';
    case Negative = 'negative';

    public function label(): string
    {
        return match ($this) {
            self::Positive => 'Positive',
            self::Neutral => 'Neutral',
            self::Negative => 'Negative',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Positive => 'bg-brand-100 text-brand-800',
            self::Neutral => 'bg-gray-100 text-gray-700',
            self::Negative => 'bg-red-100 text-red-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
