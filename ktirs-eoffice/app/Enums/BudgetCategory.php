<?php

namespace App\Enums;

/** The three parts of a government budget. */
enum BudgetCategory: string
{
    case Personnel = 'personnel';
    case Overhead = 'overhead';
    case Capital = 'capital';

    public function label(): string
    {
        return match ($this) {
            self::Personnel => 'Personnel cost',
            self::Overhead => 'Overhead cost',
            self::Capital => 'Capital expenditure',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
