<?php

namespace App\Enums;

/** How a letter reached Registry, or how Registry sent it out. */
enum DeliveryMethod: string
{
    case Hand = 'hand';
    case Post = 'post';
    case Courier = 'courier';
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Hand => 'By hand / dispatch rider',
            self::Post => 'Post (NIPOST)',
            self::Courier => 'Courier',
            self::Email => 'Email',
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
