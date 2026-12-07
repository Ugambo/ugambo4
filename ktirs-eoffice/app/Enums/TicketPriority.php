<?php

namespace App\Enums;

use App\Models\Setting;

/** How urgent a help desk request is; it sets the deadline. */
enum TicketPriority: string
{
    case Critical = 'critical';
    case High = 'high';
    case Normal = 'normal';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Critical: nobody can work',
            self::High => 'High: one person cannot work',
            self::Normal => 'Normal',
            self::Low => 'Low: when time allows',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Critical => 'bg-red-100 text-red-800',
            self::High => 'bg-gold-100 text-gold-900',
            self::Normal => 'bg-gray-100 text-gray-700',
            self::Low => 'bg-gray-100 text-gray-500',
        };
    }

    /** Working days allowed (0 = the same working day). */
    public function days(): int
    {
        return match ($this) {
            self::Critical => 0,
            self::High => (int) Setting::get('ict_days_high', 1),
            self::Normal => (int) Setting::get('ict_days_normal', 3),
            self::Low => (int) Setting::get('ict_days_low', 5),
        };
    }

    public function short(): string
    {
        return ucfirst($this->value);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
