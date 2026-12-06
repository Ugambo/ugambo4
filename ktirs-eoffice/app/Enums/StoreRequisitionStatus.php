<?php

namespace App\Enums;

/** Where an approved store requisition stands with the store. */
enum StoreRequisitionStatus: string
{
    case Awaiting = 'awaiting';
    case PartIssued = 'part_issued';
    case Issued = 'issued';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Awaiting => 'Waiting to be issued',
            self::PartIssued => 'Partly issued',
            self::Issued => 'Issued in full',
            self::Closed => 'Closed by the store',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Awaiting => 'bg-gold-100 text-gold-900',
            self::PartIssued => 'bg-orange-100 text-orange-800',
            self::Issued => 'bg-brand-100 text-brand-800',
            self::Closed => 'bg-gray-100 text-gray-700',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Awaiting, self::PartIssued], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
