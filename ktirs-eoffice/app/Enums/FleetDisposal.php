<?php

namespace App\Enums;

/** How a vehicle left the fleet. */
enum FleetDisposal: string
{
    case Auction = 'auction';
    case Boarded = 'boarded';
    case Transferred = 'transferred';
    case WrittenOff = 'written_off';
    case Stolen = 'stolen';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Auction => 'Sold at auction',
            self::Boarded => 'Boarded (sold to staff)',
            self::Transferred => 'Transferred to another MDA',
            self::WrittenOff => 'Written off (accident or beyond repair)',
            self::Stolen => 'Stolen',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
