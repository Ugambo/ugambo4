<?php

namespace App\Enums;

/** Where a risk stands: open (assessed), being treated (mitigation under way), or closed. */
enum RiskStatus: string
{
    case Open = 'open';
    case Treating = 'treating';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Treating => 'Being treated',
            self::Closed => 'Closed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-sky-100 text-sky-800',
            self::Treating => 'bg-gold-100 text-gold-900',
            self::Closed => 'bg-gray-100 text-gray-700',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
