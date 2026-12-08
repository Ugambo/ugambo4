<?php

namespace App\Enums;

use App\Models\RoadListItem;

/** The offences Road Taxes started with; the list in use is editable (RoadListItem, Road taxes → Lists). */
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

    /** The offences in use, from the editable list (Road taxes → Lists). @return array<string, string> */
    public static function options(RoadListItem|self|string|null $keep = null): array
    {
        return RoadListItem::options(RoadListItem::OFFENCE, $keep);
    }

    /** Its line in the fee schedule. */
    public function feeItem(): string
    {
        return 'offence_'.$this->value;
    }
}
