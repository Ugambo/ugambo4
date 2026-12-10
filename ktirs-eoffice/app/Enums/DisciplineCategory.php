<?php

namespace App\Enums;

/** What an officer is queried for. */
enum DisciplineCategory: string
{
    case Absence = 'absence';
    case Lateness = 'lateness';
    case Insubordination = 'insubordination';
    case Negligence = 'negligence';
    case Misconduct = 'misconduct';
    case Financial = 'financial';
    case Property = 'property';
    case Confidentiality = 'confidentiality';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Absence => 'Absence without leave',
            self::Lateness => 'Persistent lateness',
            self::Insubordination => 'Insubordination',
            self::Negligence => 'Negligence of duty',
            self::Misconduct => 'Misconduct',
            self::Financial => 'Financial impropriety or fraud',
            self::Property => 'Loss or misuse of Service property',
            self::Confidentiality => 'Breach of confidentiality',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
