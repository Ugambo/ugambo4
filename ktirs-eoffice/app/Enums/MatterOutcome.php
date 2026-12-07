<?php

namespace App\Enums;

/** How a legal matter ended. */
enum MatterOutcome: string
{
    case Won = 'won';
    case Lost = 'lost';
    case Settled = 'settled';
    case Paid = 'paid';
    case StruckOut = 'struck_out';
    case Withdrawn = 'withdrawn';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Won => 'Won (judgment for KTIRS)',
            self::Lost => 'Lost (judgment against KTIRS)',
            self::Settled => 'Settled out of court',
            self::Paid => 'Paid in full (claim satisfied)',
            self::StruckOut => 'Struck out or dismissed',
            self::Withdrawn => 'Withdrawn or discontinued',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
