<?php

namespace App\Enums;

/** What an ICT help desk request is about. */
enum TicketCategory: string
{
    case Hardware = 'hardware';
    case Software = 'software';
    case Network = 'network';
    case Account = 'account';
    case Email = 'email';
    case Printer = 'printer';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Hardware => 'Computer or hardware',
            self::Software => 'Software or application',
            self::Network => 'Network or internet',
            self::Account => 'e-Office account or password',
            self::Email => 'Email',
            self::Printer => 'Printer or scanner',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
