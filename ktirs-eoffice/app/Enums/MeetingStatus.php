<?php

namespace App\Enums;

/** Where a meeting stands, from its preparation to approved minutes. */
enum MeetingStatus: string
{
    case Draft = 'draft';
    case Called = 'called';
    case Held = 'held';
    case WithChair = 'with_chair';
    case Approved = 'approved';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Being prepared',
            self::Called => 'Notice sent',
            self::Held => 'Held: minutes being written',
            self::WithChair => 'Minutes with the chair',
            self::Approved => 'Minutes approved',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-100 text-gray-700',
            self::Called => 'bg-blue-100 text-blue-800',
            self::Held => 'bg-gold-100 text-gold-900',
            self::WithChair => 'bg-gold-100 text-gold-900',
            self::Approved => 'bg-brand-100 text-brand-800',
            self::Cancelled => 'bg-gray-100 text-gray-500',
        };
    }

    /** Minutes not yet approved. */
    public function minutesPending(): bool
    {
        return in_array($this, [self::Held, self::WithChair], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
