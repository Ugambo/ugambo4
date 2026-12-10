<?php

namespace App\Enums;

/** Kinds of fixed asset kept in the general register (computers and other ICT equipment are in ICT's register; vehicles in the fleet). */
enum FixedAssetCategory: string
{
    case Furniture = 'furniture';
    case Building = 'building';
    case Generator = 'generator';
    case Plant = 'plant';
    case OfficeEquipment = 'office_equipment';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Furniture => 'Furniture and fittings',
            self::Building => 'Land and buildings',
            self::Generator => 'Generators',
            self::Plant => 'Plant and machinery (air conditioners, pumps, solar)',
            self::OfficeEquipment => 'Office equipment (safes, shredders, binding machines)',
            self::Other => 'Other',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Furniture => 'Furniture',
            self::Building => 'Building',
            self::Generator => 'Generator',
            self::Plant => 'Plant',
            self::OfficeEquipment => 'Office equipment',
            self::Other => 'Other',
        };
    }

    /** The middle part of the asset tag, e.g. KTIRS/FA/GEN/0001. */
    public function code(): string
    {
        return match ($this) {
            self::Furniture => 'FUR',
            self::Building => 'BLD',
            self::Generator => 'GEN',
            self::Plant => 'PLT',
            self::OfficeEquipment => 'OEQ',
            self::Other => 'OTH',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
