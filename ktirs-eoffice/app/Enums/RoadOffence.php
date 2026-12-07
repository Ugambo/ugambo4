<?php

namespace App\Enums;

/** Road traffic offences booked by Road Taxes enforcement. */
enum RoadOffence: string
{
    case NoLicence = 'no_licence';
    case ExpiredLicence = 'expired_licence';
    case NoRoadworthiness = 'no_roadworthiness';
    case NoHackneyPermit = 'no_hackney_permit';
    case NoPlate = 'no_plate';
    case Unregistered = 'unregistered';
    case NoDriversLicence = 'no_drivers_licence';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::NoLicence => 'No vehicle licence',
            self::ExpiredLicence => 'Expired vehicle licence',
            self::NoRoadworthiness => 'No roadworthiness certificate',
            self::NoHackneyPermit => 'No hackney permit',
            self::NoPlate => 'No number plate',
            self::Unregistered => 'Unregistered vehicle',
            self::NoDriversLicence => 'No driver\'s licence',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }

    /** Its line in the fee schedule. */
    public function feeItem(): string
    {
        return 'offence_'.$this->value;
    }
}
