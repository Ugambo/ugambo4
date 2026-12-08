<?php

namespace App\Enums;

use App\Models\RoadListItem;

/** Kinds of number plate held in stock. */
enum PlateCategory: string
{
    case Private = 'private';
    case Commercial = 'commercial';
    case Government = 'government';
    case Motorcycle = 'motorcycle';
    case Dealer = 'dealer';

    public function label(): string
    {
        return match ($this) {
            self::Private => 'Private',
            self::Commercial => 'Commercial',
            self::Government => 'Government',
            self::Motorcycle => 'Motorcycle / tricycle',
            self::Dealer => 'Dealer',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }

    /** The plate category a vehicle of this type normally takes. */
    public static function forVehicle(VehicleType|RoadListItem $type): self
    {
        if ($type instanceof RoadListItem) {
            return $type->plateCategory();
        }

        return match ($type) {
            VehicleType::Commercial, VehicleType::Bus, VehicleType::Truck, VehicleType::Trailer, VehicleType::Tractor => self::Commercial,
            VehicleType::Motorcycle, VehicleType::Tricycle => self::Motorcycle,
            VehicleType::Government => self::Government,
            default => self::Private,
        };
    }
}
