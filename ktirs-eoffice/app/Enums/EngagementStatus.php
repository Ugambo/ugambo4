<?php

namespace App\Enums;

/** Where an internal audit stands. */
enum EngagementStatus: string
{
    case Planned = 'planned';
    case Fieldwork = 'fieldwork';
    case Reported = 'reported';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planned',
            self::Fieldwork => 'Fieldwork in progress',
            self::Reported => 'Report issued; findings followed up',
            self::Closed => 'Closed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Planned => 'bg-gray-100 text-gray-700',
            self::Fieldwork => 'bg-blue-100 text-blue-800',
            self::Reported => 'bg-gold-100 text-gold-900',
            self::Closed => 'bg-brand-100 text-brand-800',
            self::Cancelled => 'bg-gray-100 text-gray-700',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Planned, self::Fieldwork, self::Reported], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
