<?php

namespace App\Enums;

/** The overall rating, from the average score (1 to 5). */
enum AppraisalRating: string
{
    case Outstanding = 'outstanding';
    case VeryGood = 'very_good';
    case Good = 'good';
    case Fair = 'fair';
    case Poor = 'poor';

    public static function fromScore(float $score): self
    {
        return match (true) {
            $score >= 4.5 => self::Outstanding,
            $score >= 3.5 => self::VeryGood,
            $score >= 2.5 => self::Good,
            $score >= 1.5 => self::Fair,
            default => self::Poor,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Outstanding => 'Outstanding',
            self::VeryGood => 'Very good',
            self::Good => 'Good',
            self::Fair => 'Fair',
            self::Poor => 'Poor',
        };
    }

    /** The lowest average score that earns this rating. */
    public function lowestScore(): float
    {
        return match ($this) {
            self::Outstanding => 4.5,
            self::VeryGood => 3.5,
            self::Good => 2.5,
            self::Fair => 1.5,
            self::Poor => 1.0,
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Outstanding => 'bg-brand-600 text-white',
            self::VeryGood => 'bg-brand-100 text-brand-800',
            self::Good => 'bg-sky-100 text-sky-800',
            self::Fair => 'bg-gold-100 text-gold-900',
            self::Poor => 'bg-red-100 text-red-800',
        };
    }
}
