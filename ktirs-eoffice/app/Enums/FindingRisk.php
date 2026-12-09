<?php

namespace App\Enums;

/** How serious an audit finding is. */
enum FindingRisk: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::High => 'High',
            self::Medium => 'Medium',
            self::Low => 'Low',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::High => 'bg-red-100 text-red-800',
            self::Medium => 'bg-gold-100 text-gold-900',
            self::Low => 'bg-brand-100 text-brand-800',
        };
    }

    /** Highest first in lists. */
    public function sortOrder(): int
    {
        return match ($this) {
            self::High => 1,
            self::Medium => 2,
            self::Low => 3,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
