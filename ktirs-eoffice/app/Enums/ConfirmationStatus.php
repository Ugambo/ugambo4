<?php

namespace App\Enums;

/** Confirmation of appointment: due, the head's report asked for, reported, recommended by HR, decided. */
enum ConfirmationStatus: string
{
    case Due = 'due';
    case ReportRequested = 'report_requested';
    case Reported = 'reported';
    case Recommended = 'recommended';
    case Decided = 'decided';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Due => 'Due',
            self::ReportRequested => 'Report asked for',
            self::Reported => 'Reported, with HR',
            self::Recommended => 'With the approver',
            self::Decided => 'Decided',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Due => 'bg-gray-100 text-gray-700',
            self::ReportRequested => 'bg-sky-100 text-sky-800',
            self::Reported => 'bg-gold-100 text-gold-900',
            self::Recommended => 'bg-gold-100 text-gold-900',
            self::Decided => 'bg-brand-100 text-brand-800',
            self::Cancelled => 'bg-gray-100 text-gray-500',
        };
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Decided, self::Cancelled], true);
    }

    /** @return string[] */
    public static function openValues(): array
    {
        return [self::Due->value, self::ReportRequested->value, self::Reported->value, self::Recommended->value];
    }
}
