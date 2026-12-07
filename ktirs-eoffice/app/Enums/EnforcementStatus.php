<?php

namespace App\Enums;

/** Where an enforcement case stands. */
enum EnforcementStatus: string
{
    case Open = 'open';
    case Complied = 'complied';
    case Legal = 'legal';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Complied => 'Complied',
            self::Legal => 'With Legal Services',
            self::Closed => 'Closed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-gold-100 text-gold-900',
            self::Complied => 'bg-brand-100 text-brand-800',
            self::Legal => 'bg-red-100 text-red-800',
            self::Closed => 'bg-gray-100 text-gray-700',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }

    public function isOpen(): bool
    {
        return $this === self::Open || $this === self::Legal;
    }
}
