<?php

namespace App\Enums;

/** Kinds of ICT equipment in the asset register. */
enum AssetCategory: string
{
    case Desktop = 'desktop';
    case Laptop = 'laptop';
    case Printer = 'printer';
    case Scanner = 'scanner';
    case Ups = 'ups';
    case Network = 'network';
    case Server = 'server';
    case Phone = 'phone';
    case Projector = 'projector';
    case Pos = 'pos';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Desktop => 'Desktop computer',
            self::Laptop => 'Laptop',
            self::Printer => 'Printer or copier',
            self::Scanner => 'Scanner',
            self::Ups => 'UPS or inverter',
            self::Network => 'Network device (router, switch, access point)',
            self::Server => 'Server or storage',
            self::Phone => 'Phone or tablet',
            self::Projector => 'Projector or screen',
            self::Pos => 'POS terminal',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
