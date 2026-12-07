<?php

namespace App\Enums;

/** Papers and permits issued by Road Taxes. */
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

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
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
        return collect(self::cases())->reject(fn ($k) => $k === self::Registration || $k->forPerson())->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all();
    }

    /** @return array<string, string> */
    public static function forPersonOptions(): array
    {
        return collect(self::cases())->filter(fn ($k) => $k->forPerson())->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all();
    }
}
