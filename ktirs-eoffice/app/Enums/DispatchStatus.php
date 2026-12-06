<?php

namespace App\Enums;

enum DispatchStatus: string
{
    case Pending = 'pending';
    case Dispatched = 'dispatched';
    case Delivered = 'delivered';
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting dispatch',
            self::Dispatched => 'Dispatched',
            self::Delivered => 'Delivered',
            self::Returned => 'Returned undelivered',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-gold-100 text-gold-900',
            self::Dispatched => 'bg-sky-100 text-sky-800',
            self::Delivered => 'bg-brand-100 text-brand-800',
            self::Returned => 'bg-red-100 text-red-800',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }
}
