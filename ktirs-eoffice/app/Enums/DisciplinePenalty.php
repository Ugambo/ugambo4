<?php

namespace App\Enums;

/**
 * The outcome of a disciplinary case. The head of Human Capital Management decides the minor ones;
 * every other penalty, and any case on an officer of Director rank or above, is for the EC.
 */
enum DisciplinePenalty: string
{
    case None = 'none';
    case Caution = 'caution';
    case Warning = 'warning';
    case Reprimand = 'reprimand';
    case Surcharge = 'surcharge';
    case Deferment = 'deferment';
    case Suspension = 'suspension';
    case Reduction = 'reduction';
    case CompulsoryRetirement = 'compulsory_retirement';
    case Termination = 'termination';
    case Dismissal = 'dismissal';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Exonerated: no penalty',
            self::Caution => 'Letter of caution',
            self::Warning => 'Letter of warning',
            self::Reprimand => 'Reprimand',
            self::Surcharge => 'Surcharge (refund of the loss)',
            self::Deferment => 'Deferment of increment',
            self::Suspension => 'Suspension from duty',
            self::Reduction => 'Reduction in rank',
            self::CompulsoryRetirement => 'Compulsory retirement',
            self::Termination => 'Termination of appointment',
            self::Dismissal => 'Dismissal',
        };
    }

    /** Decided by the head of Human Capital Management; the rest go to the EC. */
    public function isMinor(): bool
    {
        return in_array($this, [self::None, self::Caution, self::Warning, self::Reprimand], true);
    }

    /** Penalties after which HR changes the officer's status on the record (suspended, retired or dismissed). */
    public function changesStatus(): bool
    {
        return in_array($this, [self::Suspension, self::CompulsoryRetirement, self::Termination, self::Dismissal], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
