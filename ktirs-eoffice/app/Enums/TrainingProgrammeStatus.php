<?php

namespace App\Enums;

enum TrainingProgrammeStatus: string
{
    case Planned = 'planned';
    case Open = 'open';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planned (plan not yet approved)',
            self::Open => 'Approved: nominations open',
            self::Completed => 'Held',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Planned => 'bg-gray-100 text-gray-700',
            self::Open => 'bg-blue-100 text-blue-800',
            self::Completed => 'bg-brand-100 text-brand-800',
            self::Cancelled => 'bg-gray-100 text-gray-500',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
