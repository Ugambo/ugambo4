<?php

namespace App\Enums;

/** Kinds of entries in the ICT licences and subscriptions register. */
enum LicenceKind: string
{
    case Software = 'software';
    case Antivirus = 'antivirus';
    case Domain = 'domain';
    case Hosting = 'hosting';
    case Internet = 'internet';
    case Support = 'support';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Software => 'Software licence',
            self::Antivirus => 'Antivirus or security',
            self::Domain => 'Domain name',
            self::Hosting => 'Hosting or cloud service',
            self::Internet => 'Internet or data link',
            self::Support => 'Support or maintenance contract',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
