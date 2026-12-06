<?php

namespace App\Enums;

enum EmploymentType: string
{
    case Permanent = 'permanent';
    case Contract = 'contract';
    case Secondment = 'secondment';
    case Casual = 'casual';

    public function label(): string
    {
        return match ($this) {
            self::Permanent => 'Permanent and pensionable',
            self::Contract => 'Contract',
            self::Secondment => 'On secondment',
            self::Casual => 'Casual / temporary',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
