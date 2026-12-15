<?php

namespace App\Enums;

/** How the paper files on a disposal list are destroyed. */
enum RecordDisposalMethod: string
{
    case Shredding = 'shredding';
    case Pulping = 'pulping';
    case Burning = 'burning';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Shredding => 'Shredding',
            self::Pulping => 'Pulping',
            self::Burning => 'Burning',
            self::Other => 'Other',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
