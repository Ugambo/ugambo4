<?php

namespace App\Enums;

enum IntelOutcome: string
{
    case Substantiated = 'substantiated';
    case Unsubstantiated = 'unsubstantiated';
    case Referred = 'referred';
    case NoFurtherAction = 'no_further_action';

    public function label(): string
    {
        return match ($this) {
            self::Substantiated => 'Substantiated',
            self::Unsubstantiated => 'Not substantiated',
            self::Referred => 'Referred for action',
            self::NoFurtherAction => 'No further action',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
