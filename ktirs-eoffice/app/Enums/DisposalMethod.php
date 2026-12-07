<?php

namespace App\Enums;

/** How ICT equipment left the register. */
enum DisposalMethod: string
{
    case Auction = 'auction';
    case Scrapped = 'scrapped';
    case Donated = 'donated';
    case Stolen = 'stolen';
    case Returned = 'returned';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Auction => 'Sold at auction',
            self::Scrapped => 'Scrapped (e-waste)',
            self::Donated => 'Donated',
            self::Stolen => 'Lost or stolen',
            self::Returned => 'Returned to the supplier',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
