<?php

namespace App\Enums;

use App\Models\RoadListItem;

/**
 * The papers and permits Road Taxes started with. The list in use is editable (RoadListItem, Road taxes → Lists);
 * these cases remain as the built-in codes the e-Office relies on (registration, change of ownership, vehicle licence).
 */
enum RoadPaperKind: string
{
    case Registration = 'registration';
    case VehicleLicence = 'vehicle_licence';
    case Roadworthiness = 'roadworthiness';
    case HackneyPermit = 'hackney_permit';
    case ChangeOfOwnership = 'change_of_ownership';
    case ProofOfOwnership = 'proof_of_ownership';
    case LearnersPermit = 'learners_permit';
    case DriversLicence = 'drivers_licence';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Registration => 'New registration and number plate',
            self::VehicleLicence => 'Vehicle licence',
            self::Roadworthiness => 'Roadworthiness certificate',
            self::HackneyPermit => 'Hackney permit',
            self::ChangeOfOwnership => 'Change of ownership',
            self::ProofOfOwnership => 'Proof of ownership',
            self::LearnersPermit => 'Learner\'s permit',
            self::DriversLicence => 'Driver\'s licence fee',
            self::Other => 'Other',
        };
    }

    /** The papers in use, from the editable list (Road taxes → Lists). @return array<string, string> */
    public static function options(): array
    {
        return RoadListItem::options(RoadListItem::PAPER);
    }

    /** Short code used in paper numbers, e.g. KTIRS/RTD/VL/2027/0001. */
    public function code(): string
    {
        return match ($this) {
            self::Registration => 'REG',
            self::VehicleLicence => 'VL',
            self::Roadworthiness => 'RW',
            self::HackneyPermit => 'HP',
            self::ChangeOfOwnership => 'COO',
            self::ProofOfOwnership => 'POO',
            self::LearnersPermit => 'LP',
            self::DriversLicence => 'DL',
            self::Other => 'OTH',
        };
    }

    /** Papers issued to a person, not for a vehicle. */
    public function forPerson(): bool
    {
        return $this === self::LearnersPermit || $this === self::DriversLicence;
    }

    /** Papers that run out and are renewed. */
    public function expires(): bool
    {
        return in_array($this, [self::VehicleLicence, self::Roadworthiness, self::HackneyPermit, self::LearnersPermit, self::DriversLicence], true);
    }

    /** What can be issued for a vehicle already on the register (registration happens once, when it is added). @return array<string, string> */
    public static function forVehicleOptions(): array
    {
        return RoadListItem::entries(RoadListItem::PAPER)->filter(fn ($e) => $e->is_active && ! $e->is(self::Registration) && ! $e->forPerson())->map(fn ($e) => $e->label)->all();
    }

    /** @return array<string, string> */
    public static function forPersonOptions(): array
    {
        return RoadListItem::entries(RoadListItem::PAPER)->filter(fn ($e) => $e->is_active && $e->forPerson())->map(fn ($e) => $e->label)->all();
    }
}
