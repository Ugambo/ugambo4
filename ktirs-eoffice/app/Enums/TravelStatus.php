<?php

namespace App\Enums;

/** Where a request to travel stands, from the head's recommendation to the retired advance. */
enum TravelStatus: string
{
    case Recommendation = 'recommendation';
    case Approval = 'approval';
    case Approved = 'approved';
    case Advanced = 'advanced';
    case Retiring = 'retiring';
    case Retired = 'retired';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Recommendation => 'With the head of unit',
            self::Approval => 'Waiting for approval',
            self::Approved => 'Approved',
            self::Advanced => 'Advance paid',
            self::Retiring => 'Retirement with Accounts',
            self::Retired => 'Retired',
            self::Rejected => 'Not approved',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Recommendation, self::Approval => 'bg-gold-100 text-gold-900',
            self::Approved, self::Advanced => 'bg-blue-100 text-blue-800',
            self::Retiring => 'bg-purple-100 text-purple-800',
            self::Retired => 'bg-brand-100 text-brand-800',
            self::Rejected => 'bg-red-100 text-red-800',
            self::Cancelled => 'bg-gray-100 text-gray-600',
        };
    }

    /** Still waiting for a decision. */
    public function pending(): bool
    {
        return in_array($this, [self::Recommendation, self::Approval], true);
    }

    /** Approved and not yet retired: the trip, the report and the retirement are still to come. */
    public function live(): bool
    {
        return in_array($this, [self::Approved, self::Advanced, self::Retiring], true);
    }

    public function closed(): bool
    {
        return in_array($this, [self::Retired, self::Rejected, self::Cancelled], true);
    }
}
