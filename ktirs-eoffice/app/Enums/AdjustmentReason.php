<?php

namespace App\Enums;

enum AdjustmentReason: string
{
    case Damaged = 'damaged';
    case Expired = 'expired';
    case Lost = 'lost';
    case Found = 'found';
    case Correction = 'correction';

    public function label(): string
    {
        return match ($this) {
            self::Damaged => 'Damaged or unserviceable (write-off)',
            self::Expired => 'Expired or obsolete (write-off)',
            self::Lost => 'Lost or missing',
            self::Found => 'Found / surplus',
            self::Correction => 'Correction of an earlier entry',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
