<?php

namespace App\Enums;

/** How a closed tax audit ended. */
enum AuditOutcome: string
{
    case Settled = 'settled';
    case Nil = 'nil';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Settled => 'Additional tax settled',
            self::Nil => 'Nil: no additional tax',
            self::Withdrawn => 'Withdrawn',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
