<?php

namespace App\Enums;

/** Where a legal matter stands. */
enum MatterStatus: string
{
    case Preparing = 'preparing';
    case InCourt = 'in_court';
    case Judgment = 'judgment';
    case Appeal = 'appeal';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Preparing => 'Being prepared (not yet in court)',
            self::InCourt => 'In court',
            self::Judgment => 'Judgment given',
            self::Appeal => 'On appeal',
            self::Closed => 'Closed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Preparing => 'bg-gold-100 text-gold-900',
            self::InCourt => 'bg-blue-100 text-blue-800',
            self::Judgment => 'bg-brand-100 text-brand-800',
            self::Appeal => 'bg-purple-100 text-purple-800',
            self::Closed => 'bg-gray-100 text-gray-700',
        };
    }

    public function isOpen(): bool
    {
        return $this !== self::Closed;
    }

    /** Stages at which the matter is before a court or tribunal (hearings can be set). */
    public function inCourt(): bool
    {
        return in_array($this, [self::InCourt, self::Judgment, self::Appeal], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
