<?php

namespace App\Enums;

/** What a department asks Legal Services for. */
enum AdviceKind: string
{
    case Opinion = 'opinion';
    case Contract = 'contract';
    case Document = 'document';
    case Dispute = 'dispute';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Opinion => 'A legal opinion',
            self::Contract => 'Review of a contract or agreement',
            self::Document => 'Review of a letter, notice or policy',
            self::Dispute => 'A dispute or threatened suit',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
