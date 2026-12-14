<?php

namespace App\Enums;

/** Where an appraisal form is: with the officer, the reporting officer, the countersigning officer, the officer again, or HR. */
enum AppraisalStatus: string
{
    case SelfAssessment = 'self';
    case Reporting = 'reporting';
    case Countersigning = 'countersigning';
    case Acknowledging = 'acknowledging';
    case Disputed = 'disputed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Lapsed = 'lapsed';

    public function label(): string
    {
        return match ($this) {
            self::SelfAssessment => 'With the officer: self-assessment',
            self::Reporting => 'With the reporting officer',
            self::Countersigning => 'With the countersigning officer',
            self::Acknowledging => 'With the officer to sign as seen',
            self::Disputed => 'Officer disagrees: with HR',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::Lapsed => 'Not completed (year closed)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::SelfAssessment => 'Self-assessment',
            self::Reporting => 'Reporting officer',
            self::Countersigning => 'Countersigning',
            self::Acknowledging => 'Officer to sign',
            self::Disputed => 'Disagreement',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::Lapsed => 'Not completed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::SelfAssessment => 'bg-gray-100 text-gray-700',
            self::Reporting, self::Countersigning => 'bg-gold-100 text-gold-900',
            self::Acknowledging => 'bg-sky-100 text-sky-800',
            self::Disputed => 'bg-red-100 text-red-800',
            self::Completed => 'bg-brand-100 text-brand-800',
            self::Cancelled, self::Lapsed => 'bg-gray-200 text-gray-600',
        };
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Completed, self::Cancelled, self::Lapsed], true);
    }

    /** Has the reporting officer's assessment been shown to the officer? */
    public function isReported(): bool
    {
        return in_array($this, [self::Acknowledging, self::Disputed, self::Completed], true);
    }

    /** @return string[] */
    public static function openValues(): array
    {
        return [self::SelfAssessment->value, self::Reporting->value, self::Countersigning->value, self::Acknowledging->value, self::Disputed->value];
    }
}
