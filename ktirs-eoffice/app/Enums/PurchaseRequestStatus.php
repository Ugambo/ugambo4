<?php

namespace App\Enums;

/** Where a purchase request stands. */
enum PurchaseRequestStatus: string
{
    case Recommendation = 'recommendation';
    case Approval = 'approval';
    case NeedsCheck = 'needs_check';
    case Sourcing = 'sourcing';
    case AwardReview = 'award_review';
    case Ordered = 'ordered';
    case Completed = 'completed';
    case FromStore = 'from_store';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Recommendation => 'With the head of unit to recommend',
            self::Approval => 'Waiting for approval',
            self::NeedsCheck => 'Approved; Procurement to check',
            self::Sourcing => 'Quotations being collected',
            self::AwardReview => 'Award above the approved sum; for approval',
            self::Ordered => 'Order issued',
            self::Completed => 'Delivered or completed',
            self::FromStore => 'Closed: supplied from Store',
            self::Rejected => 'Not approved',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Recommendation, self::Approval, self::AwardReview => 'bg-gold-100 text-gold-900',
            self::NeedsCheck, self::Sourcing => 'bg-blue-100 text-blue-800',
            self::Ordered => 'bg-purple-100 text-purple-800',
            self::Completed, self::FromStore => 'bg-brand-100 text-brand-800',
            self::Rejected, self::Cancelled => 'bg-gray-100 text-gray-700',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** @return self[] */
    public static function open(): array
    {
        return [self::Recommendation, self::Approval, self::NeedsCheck, self::Sourcing, self::AwardReview, self::Ordered];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
