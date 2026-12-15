<?php

namespace App\Enums;

enum DirectiveStatus: string
{
    case Open = 'open';
    case Completed = 'completed';
    case Closed = 'closed';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Completed => 'Completed',
            self::Closed => 'Closed',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-sky-100 text-sky-800',
            self::Completed => 'bg-brand-100 text-brand-800',
            self::Closed => 'bg-gray-200 text-gray-700',
            self::Withdrawn => 'bg-gray-100 text-gray-500',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Open;
    }
}
