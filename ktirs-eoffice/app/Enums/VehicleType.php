<?php

namespace App\Enums;

/** Kinds of vehicle on the register; fees can differ by kind. */
enum VehicleType: string
{
    case PrivateCar = 'private_car';
    case Commercial = 'commercial';
    case Bus = 'bus';
    case Truck = 'truck';
    case Motorcycle = 'motorcycle';
    case Tricycle = 'tricycle';
    case Trailer = 'trailer';
    case Tractor = 'tractor';
    case Government = 'government';

    public function label(): string
    {
        return match ($this) {
            self::PrivateCar => 'Private car / SUV',
            self::Commercial => 'Commercial car (taxi / hackney)',
            self::Bus => 'Bus',
            self::Truck => 'Truck / lorry',
            self::Motorcycle => 'Motorcycle',
            self::Tricycle => 'Tricycle (keke)',
            self::Trailer => 'Trailer',
            self::Tractor => 'Tractor / equipment',
            self::Government => 'Government vehicle',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
