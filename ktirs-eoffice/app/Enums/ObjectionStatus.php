<?php

namespace App\Enums;

/** Where an objection to an assessment stands. */
enum ObjectionStatus: string
{
    case Received = 'received';
    case UnderReview = 'under_review';
    case Upheld = 'upheld';
    case PartlyUpheld = 'partly_upheld';
    case Refused = 'refused';
    case Withdrawn = 'withdrawn';
    case Appealed = 'appealed';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::UnderReview => 'Under review',
            self::Upheld => 'Upheld (assessment withdrawn)',
            self::PartlyUpheld => 'Partly upheld (assessment revised)',
            self::Refused => 'Refused (assessment stands)',
            self::Withdrawn => 'Withdrawn by taxpayer',
            self::Appealed => 'Appealed to the Tax Appeal Tribunal',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Received => 'bg-blue-100 text-blue-800',
            self::UnderReview => 'bg-blue-100 text-blue-800',
            self::Upheld => 'bg-brand-100 text-brand-800',
            self::PartlyUpheld => 'bg-gold-100 text-gold-900',
            self::Refused => 'bg-red-100 text-red-800',
            self::Withdrawn => 'bg-gray-100 text-gray-700',
            self::Appealed => 'bg-orange-100 text-orange-800',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Received, self::UnderReview], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
