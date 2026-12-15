<?php

namespace App\Enums;

/** Where an activity of the annual plan stands. */
enum ActivityStatus: string
{
    case NotStarted = 'not_started';
    case OnTrack = 'on_track';
    case AtRisk = 'at_risk';
    case Behind = 'behind';
    case Done = 'done';
    case Dropped = 'dropped';

    public function label(): string
    {
        return match ($this) {
            self::NotStarted => 'Not started',
            self::OnTrack => 'On track',
            self::AtRisk => 'At risk',
            self::Behind => 'Behind',
            self::Done => 'Done',
            self::Dropped => 'Dropped',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::NotStarted => 'bg-gray-200 text-gray-700',
            self::OnTrack => 'bg-sky-100 text-sky-800',
            self::AtRisk => 'bg-gold-100 text-gold-900',
            self::Behind => 'bg-red-100 text-red-800',
            self::Done => 'bg-brand-100 text-brand-800',
            self::Dropped => 'bg-gray-200 text-gray-500',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
