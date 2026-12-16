<?php

namespace App\Enums;

/** A working paper: drafted by the auditor, sent for review, returned for more work, or reviewed (and locked). */
enum PaperStatus: string
{
    case Draft = 'draft';
    case ForReview = 'for_review';
    case Returned = 'returned';
    case Reviewed = 'reviewed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::ForReview => 'For review',
            self::Returned => 'Returned',
            self::Reviewed => 'Reviewed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-100 text-gray-700',
            self::ForReview => 'bg-sky-100 text-sky-800',
            self::Returned => 'bg-gold-100 text-gold-900',
            self::Reviewed => 'bg-brand-100 text-brand-800',
        };
    }

    /** The preparer can still change it. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Returned], true);
    }
}
