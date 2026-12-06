<?php

namespace App\Enums;

enum FileCategory: string
{
    case Personal = 'personal';
    case Policy = 'policy';
    case Subject = 'subject';
    case Taxpayer = 'taxpayer';
    case Administrative = 'administrative';
    case Legal = 'legal';
    case Project = 'project';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Personal => 'Personal file (staff)',
            self::Policy => 'Policy file',
            self::Subject => 'Subject file',
            self::Taxpayer => 'Taxpayer file',
            self::Administrative => 'Administrative file',
            self::Legal => 'Legal file',
            self::Project => 'Project file',
            self::Other => 'Other',
        };
    }

    /** Used in new file numbers ({CAT}). */
    public function code(): string
    {
        return match ($this) {
            self::Personal => 'PF',
            self::Policy => 'POL',
            self::Subject => 'SF',
            self::Taxpayer => 'TF',
            self::Administrative => 'ADM',
            self::Legal => 'LEG',
            self::Project => 'PRJ',
            self::Other => 'GEN',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
