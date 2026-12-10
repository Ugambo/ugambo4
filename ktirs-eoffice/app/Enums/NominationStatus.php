<?php

namespace App\Enums;

/** Where an officer's place on a training programme stands. */
enum NominationStatus: string
{
    case Requested = 'requested';
    case Nominated = 'nominated';
    case Approved = 'approved';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';
    case Attended = 'attended';
    case Absent = 'absent';
    case Reported = 'reported';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Asked; with the head of unit to recommend',
            self::Nominated => 'Nominated; with HR to approve',
            self::Approved => 'Approved to attend',
            self::Declined => 'Not approved',
            self::Withdrawn => 'Withdrawn',
            self::Attended => 'Attended; report back due',
            self::Absent => 'Did not attend',
            self::Reported => 'Report back in; with HR',
            self::Completed => 'Completed; on the record',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Requested, self::Nominated => 'bg-gold-100 text-gold-900',
            self::Approved, self::Reported => 'bg-blue-100 text-blue-800',
            self::Attended => 'bg-purple-100 text-purple-800',
            self::Completed => 'bg-brand-100 text-brand-800',
            self::Absent => 'bg-red-100 text-red-800',
            self::Declined, self::Withdrawn => 'bg-gray-100 text-gray-700',
        };
    }

    /** Holds (or may still take) a place on the programme. */
    public function holdsPlace(): bool
    {
        return in_array($this, [self::Approved, self::Attended, self::Reported, self::Completed], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
