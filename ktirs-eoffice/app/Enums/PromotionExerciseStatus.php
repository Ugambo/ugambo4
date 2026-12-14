<?php

namespace App\Enums;

enum PromotionExerciseStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Implemented = 'implemented';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'HR preparing the list',
            self::Submitted => 'With the EC for approval',
            self::Approved => 'Approved: to put on the records',
            self::Implemented => 'Done: records updated, letters issued',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-100 text-gray-700',
            self::Submitted => 'bg-gold-100 text-gold-900',
            self::Approved => 'bg-sky-100 text-sky-800',
            self::Implemented => 'bg-brand-100 text-brand-800',
        };
    }
}
