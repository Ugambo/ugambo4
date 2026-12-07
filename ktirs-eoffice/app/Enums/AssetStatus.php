<?php

namespace App\Enums;

/** Where a piece of ICT equipment stands. Disposed equipment stays on the register for the record. */
enum AssetStatus: string
{
    case InStore = 'in_store';
    case Assigned = 'assigned';
    case UnderRepair = 'under_repair';
    case Faulty = 'faulty';
    case Disposed = 'disposed';

    public function label(): string
    {
        return match ($this) {
            self::InStore => 'In the ICT store',
            self::Assigned => 'In use',
            self::UnderRepair => 'Under repair',
            self::Faulty => 'Faulty, awaiting a decision',
            self::Disposed => 'Disposed of',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::InStore => 'bg-gray-100 text-gray-700',
            self::Assigned => 'bg-brand-100 text-brand-800',
            self::UnderRepair => 'bg-blue-100 text-blue-800',
            self::Faulty => 'bg-gold-100 text-gold-900',
            self::Disposed => 'bg-red-100 text-red-800',
        };
    }

    public function isActive(): bool
    {
        return $this !== self::Disposed;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
