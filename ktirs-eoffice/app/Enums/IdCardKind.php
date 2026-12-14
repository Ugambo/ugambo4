<?php

namespace App\Enums;

enum IdCardKind: string
{
    case New = 'new';
    case Renewal = 'renewal';
    case Replacement = 'replacement';

    public function label(): string
    {
        return match ($this) {
            self::New => 'First card',
            self::Renewal => 'Renewal',
            self::Replacement => 'Replacement',
        };
    }
}
