<?php

namespace App\Enums;

enum Urgency: string
{
    case Normal = 'normal';
    case Urgent = 'urgent';
    case VeryUrgent = 'very_urgent';

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::Urgent => 'Urgent',
            self::VeryUrgent => 'Very urgent',
        };
    }

    /** Higher sorts first in the inbox. */
    public function weight(): int
    {
        return match ($this) {
            self::Normal => 1,
            self::Urgent => 2,
            self::VeryUrgent => 3,
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Normal => 'bg-gray-100 text-gray-700',
            self::Urgent => 'bg-gold-200 text-gold-900',
            self::VeryUrgent => 'bg-red-600 text-white',
        };
    }

    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }
}
