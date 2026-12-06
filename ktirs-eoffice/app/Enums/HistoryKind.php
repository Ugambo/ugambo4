<?php

namespace App\Enums;

enum HistoryKind: string
{
    case Promotion = 'promotion';
    case Training = 'training';
    case Discipline = 'discipline';
    case Commendation = 'commendation';
    case Status = 'status';
    case Note = 'note';

    public function label(): string
    {
        return match ($this) {
            self::Promotion => 'Promotion / upgrading',
            self::Training => 'Training / course',
            self::Discipline => 'Query / disciplinary',
            self::Commendation => 'Commendation / award',
            self::Status => 'Status change',
            self::Note => 'Note',
        };
    }

    public function dotClasses(): string
    {
        return match ($this) {
            self::Promotion => 'bg-brand-600',
            self::Training => 'bg-sky-500',
            self::Discipline => 'bg-red-500',
            self::Commendation => 'bg-gold-500',
            self::Status => 'bg-gray-800',
            self::Note => 'bg-gray-400',
        };
    }

    /** Kinds HR records by hand (status changes are written by the status form). */
    public static function options(): array
    {
        return collect(self::cases())->reject(fn (self $k) => $k === self::Status)->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
