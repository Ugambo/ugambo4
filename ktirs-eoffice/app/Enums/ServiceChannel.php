<?php

namespace App\Enums;

/** How a taxpayer reached the service desk. */
enum ServiceChannel: string
{
    case WalkIn = 'walk_in';
    case Phone = 'phone';
    case Email = 'email';
    case Letter = 'letter';
    case Social = 'social';
    case Website = 'website';

    public function label(): string
    {
        return match ($this) {
            self::WalkIn => 'Walk-in',
            self::Phone => 'Phone call',
            self::Email => 'Email',
            self::Letter => 'Letter',
            self::Social => 'WhatsApp or social media',
            self::Website => 'Website',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
