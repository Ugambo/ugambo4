<?php

namespace App\Enums;

/**
 * Who sees a case, besides the EC, the lead officer and the people named on it:
 * restricted: the head of the unit and every intelligence officer; confidential: the head of the unit;
 * secret: nobody else, not even the head unless named (for a case that touches the unit itself).
 */
enum IntelClassification: string
{
    case Restricted = 'restricted';
    case Confidential = 'confidential';
    case Secret = 'secret';

    public function label(): string
    {
        return match ($this) {
            self::Restricted => 'Restricted',
            self::Confidential => 'Confidential',
            self::Secret => 'Secret',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::Restricted => 'The EC, the head of the unit, every intelligence officer and the people named on it.',
            self::Confidential => 'The EC, the head of the unit, the lead officer and the people named on it.',
            self::Secret => 'Only the EC, the lead officer and the people named on it, not even the head of the unit unless named.',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Restricted => 'bg-gold-100 text-gold-900',
            self::Confidential => 'bg-red-100 text-red-800',
            self::Secret => 'bg-red-700 text-white',
        };
    }
}
