<?php

namespace App\Enums;

enum TrainingKind: string
{
    case InHouse = 'in_house';
    case Local = 'local';
    case Foreign = 'foreign';
    case Conference = 'conference';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::InHouse => 'In-house course',
            self::Local => 'External course in Nigeria',
            self::Foreign => 'Course abroad',
            self::Conference => 'Conference, seminar or workshop',
            self::Online => 'Online course',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
