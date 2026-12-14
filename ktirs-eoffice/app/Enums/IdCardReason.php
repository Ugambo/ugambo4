<?php

namespace App\Enums;

/** Why a card is being replaced. */
enum IdCardReason: string
{
    case Lost = 'lost';
    case Damaged = 'damaged';
    case Changed = 'changed';

    public function label(): string
    {
        return match ($this) {
            self::Lost => 'Lost or stolen',
            self::Damaged => 'Damaged or worn',
            self::Changed => 'Details changed (promotion, posting, name)',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $r) => [$r->value => $r->label()])->all();
    }
}
