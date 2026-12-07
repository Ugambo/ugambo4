<?php

namespace App\Enums;

/** Desk audit (papers at the office) or field audit (at the taxpayer's premises). */
enum AuditType: string
{
    case Desk = 'desk';
    case Field = 'field';

    public function label(): string
    {
        return match ($this) {
            self::Desk => 'Desk audit',
            self::Field => 'Field audit',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
