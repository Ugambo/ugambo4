<?php

namespace App\Enums;

/** Who or what came through the gate. */
enum GateEntryKind: string
{
    case Visitor = 'visitor';
    case Vehicle = 'vehicle';
    case Delivery = 'delivery';
    case Contractor = 'contractor';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Visitor => 'Visitor',
            self::Vehicle => 'Vehicle',
            self::Delivery => 'Delivery or supplier',
            self::Contractor => 'Contractor or workman',
            self::Staff => 'Staff out of hours',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
