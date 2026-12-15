<?php

namespace App\Enums;

/** The kind of security incident. */
enum IncidentKind: string
{
    case Theft = 'theft';
    case Trespass = 'trespass';
    case Damage = 'damage';
    case Fire = 'fire';
    case Accident = 'accident';
    case Assault = 'assault';
    case Threat = 'threat';
    case LostProperty = 'lost_property';
    case Suspicious = 'suspicious';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Theft => 'Theft or burglary',
            self::Trespass => 'Trespass or forced entry',
            self::Damage => 'Damage to property',
            self::Fire => 'Fire',
            self::Accident => 'Accident or injury',
            self::Assault => 'Assault or fight',
            self::Threat => 'Threat, harassment or unrest',
            self::LostProperty => 'Lost or found property',
            self::Suspicious => 'Suspicious person, vehicle or package',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
