<?php

namespace App\Enums;

/** Where a fixed asset stands in the register. */
enum FixedAssetStatus: string
{
    case InUse = 'in_use';
    case UnderRepair = 'under_repair';
    case DisposalRequested = 'disposal_requested';
    case Disposed = 'disposed';

    public function label(): string
    {
        return match ($this) {
            self::InUse => 'In use',
            self::UnderRepair => 'Under repair',
            self::DisposalRequested => 'Disposal requested',
            self::Disposed => 'Disposed of',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::InUse => 'bg-brand-100 text-brand-800',
            self::UnderRepair => 'bg-blue-100 text-blue-800',
            self::DisposalRequested => 'bg-gold-100 text-gold-900',
            self::Disposed => 'bg-gray-100 text-gray-700',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
