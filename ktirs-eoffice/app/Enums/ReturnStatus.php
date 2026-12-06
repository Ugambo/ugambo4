<?php

namespace App\Enums;

/** Where a monthly collection return stands. */
enum ReturnStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Verified = 'verified';
    case Queried = 'queried';
    case Accepted = 'accepted';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Being prepared',
            self::Submitted => 'Submitted: with the Director',
            self::Verified => 'Verified: with Revenue Accounting',
            self::Queried => 'Queried: back with the office',
            self::Accepted => 'Accepted',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Submitted',
            self::Verified => 'Verified',
            self::Queried => 'Queried',
            self::Accepted => 'Accepted',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-100 text-gray-700',
            self::Submitted, self::Verified => 'bg-gold-100 text-gold-900',
            self::Queried => 'bg-red-100 text-red-800',
            self::Accepted => 'bg-brand-100 text-brand-800',
        };
    }

    /** Still with the office (editable). */
    public function isWithOffice(): bool
    {
        return $this === self::Draft || $this === self::Queried;
    }

    /** Sent to headquarters (counts as received for the "late" check). */
    public function isReceived(): bool
    {
        return ! $this->isWithOffice();
    }
}
