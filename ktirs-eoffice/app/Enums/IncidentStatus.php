<?php

namespace App\Enums;

/** Where an incident report stands. */
enum IncidentStatus: string
{
    case Reported = 'reported';
    case Investigating = 'investigating';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Reported => 'Reported: to look into',
            self::Investigating => 'Being investigated',
            self::Closed => 'Closed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Reported => 'bg-gold-100 text-gold-900',
            self::Investigating => 'bg-sky-100 text-sky-800',
            self::Closed => 'bg-brand-100 text-brand-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
