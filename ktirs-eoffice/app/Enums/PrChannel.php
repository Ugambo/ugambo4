<?php

namespace App\Enums;

/** Where something is published or broadcast. */
enum PrChannel: string
{
    case Newspaper = 'newspaper';
    case Radio = 'radio';
    case Television = 'television';
    case Online = 'online';
    case SocialMedia = 'social_media';
    case Print = 'print';
    case Event = 'event';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Newspaper => 'Newspaper',
            self::Radio => 'Radio',
            self::Television => 'Television',
            self::Online => 'Online news',
            self::SocialMedia => 'Social media',
            self::Print => 'Posters, flyers, billboards',
            self::Event => 'Event or press conference',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
