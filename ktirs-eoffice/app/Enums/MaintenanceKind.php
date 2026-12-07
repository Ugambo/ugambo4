<?php

namespace App\Enums;

/** What a maintenance job is for. */
enum MaintenanceKind: string
{
    case Service = 'service';
    case Repair = 'repair';
    case Tyres = 'tyres';
    case Battery = 'battery';
    case Accident = 'accident';
    case Bodywork = 'bodywork';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Service => 'Routine service',
            self::Repair => 'Repair (mechanical or electrical)',
            self::Tyres => 'Tyres',
            self::Battery => 'Battery',
            self::Accident => 'Accident repair',
            self::Bodywork => 'Body work and paint',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
