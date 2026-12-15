<?php

namespace App\Enums;

/** What a unit asks Public Relations for. */
enum PrRequestKind: string
{
    case PressRelease = 'press_release';
    case Publicity = 'publicity';
    case MediaAppearance = 'media_appearance';
    case EventCoverage = 'event_coverage';
    case Advert = 'advert';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PressRelease => 'A press release',
            self::Publicity => 'Publicity or an announcement to taxpayers',
            self::MediaAppearance => 'A radio or TV appearance',
            self::EventCoverage => 'Coverage of an event (photos, report)',
            self::Advert => 'A newspaper or online advert',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
