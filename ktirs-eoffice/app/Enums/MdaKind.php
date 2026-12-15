<?php

namespace App\Enums;

/** An MDA that collects non-tax revenue for the State. */
enum MdaKind: string
{
    case Ministry = 'ministry';
    case Department = 'department';
    case Agency = 'agency';
    case Board = 'board';
    case Institution = 'institution';
    case LocalGovernment = 'local_government';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Ministry => 'Ministry',
            self::Department => 'Department or extra-ministerial office',
            self::Agency => 'Agency or parastatal',
            self::Board => 'Board or commission',
            self::Institution => 'School, hospital or institution',
            self::LocalGovernment => 'Local government',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
