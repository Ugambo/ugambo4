<?php

namespace App\Enums;

enum PromotionCandidateStatus: string
{
    case Listed = 'listed';
    case Recommended = 'recommended';
    case NotRecommended = 'not_recommended';
    case Approved = 'approved';
    case NotApproved = 'not_approved';
    case Promoted = 'promoted';

    public function label(): string
    {
        return match ($this) {
            self::Listed => 'Listed: HR to recommend',
            self::Recommended => 'Recommended',
            self::NotRecommended => 'Not recommended',
            self::Approved => 'Approved by the EC',
            self::NotApproved => 'Not approved',
            self::Promoted => 'Promoted',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Listed => 'bg-gray-100 text-gray-700',
            self::Recommended => 'bg-gold-100 text-gold-900',
            self::NotRecommended, self::NotApproved => 'bg-gray-200 text-gray-600',
            self::Approved => 'bg-sky-100 text-sky-800',
            self::Promoted => 'bg-brand-100 text-brand-800',
        };
    }
}
