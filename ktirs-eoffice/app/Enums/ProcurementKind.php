<?php

namespace App\Enums;

/** What a purchase request is for: goods come into a store; services and works are certified done. */
enum ProcurementKind: string
{
    case Goods = 'goods';
    case Services = 'services';
    case Works = 'works';

    public function label(): string
    {
        return match ($this) {
            self::Goods => 'Goods',
            self::Services => 'Services',
            self::Works => 'Works',
        };
    }

    /** Works are let by contract; goods and services by a local purchase order. */
    public function orderKind(): string
    {
        return $this === self::Works ? 'contract' : 'lpo';
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
