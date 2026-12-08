<?php

namespace App\Enums;

use App\Models\RoadListItem;

/** The kinds of vehicle Road Taxes started with; the list in use is editable (RoadListItem, Road taxes → Lists). */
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

    /** The kinds in use, from the editable list (Road taxes → Lists). @return array<string, string> */
    /** Active kinds of vehicle, plus $keep (a record's current kind) if it was switched off. */
    public static function options(RoadListItem|self|string|null $keep = null): array
    {
        return RoadListItem::options(RoadListItem::VEHICLE_TYPE, $keep);
    }
}
