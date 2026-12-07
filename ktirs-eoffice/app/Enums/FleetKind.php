<?php

namespace App\Enums;

/** Kinds of vehicle in the Service's own fleet. */
enum FleetKind: string
{
    case Car = 'car';
    case Suv = 'suv';
    case Pickup = 'pickup';
    case Bus = 'bus';
    case Truck = 'truck';
    case Motorcycle = 'motorcycle';
    case Tricycle = 'tricycle';

    public function label(): string
    {
        return match ($this) {
            self::Car => 'Saloon car',
            self::Suv => 'SUV / jeep',
            self::Pickup => 'Pick-up / van',
            self::Bus => 'Bus (staff or field)',
            self::Truck => 'Truck',
            self::Motorcycle => 'Motorcycle',
            self::Tricycle => 'Tricycle',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
