<?php

namespace App\Enums;

/** How a fixed asset left the register. */
enum AssetDisposalMethod: string
{
    case Auction = 'auction';
    case Scrapped = 'scrapped';
    case Transferred = 'transferred';
    case Donated = 'donated';
    case Demolished = 'demolished';
    case Lost = 'lost';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Auction => 'Sold at auction',
            self::Scrapped => 'Scrapped',
            self::Transferred => 'Transferred to another government body',
            self::Donated => 'Donated',
            self::Demolished => 'Demolished',
            self::Lost => 'Lost or stolen',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
