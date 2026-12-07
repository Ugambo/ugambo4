<?php

namespace App\Enums;

/** Kinds of taxpayer education and outreach. */
enum OutreachKind: string
{
    case Workshop = 'workshop';
    case Broadcast = 'broadcast';
    case Market = 'market';
    case School = 'school';
    case Online = 'online';
    case Press = 'press';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Workshop => 'Workshop or seminar',
            self::Broadcast => 'Radio or TV programme',
            self::Market => 'Market or community visit',
            self::School => 'Schools and tax clubs',
            self::Online => 'Social media campaign',
            self::Press => 'Press release or briefing',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
