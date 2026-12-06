<?php

namespace App\Enums;

enum CircularAudience: string
{
    case All = 'all';
    case Directorates = 'directorates';
    case Users = 'users';

    public function label(): string
    {
        return match ($this) {
            self::All => 'All staff',
            self::Directorates => 'Chosen directorates',
            self::Users => 'Chosen people',
        };
    }
}
