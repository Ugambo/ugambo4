<?php

namespace App\Enums;

enum StockCategory: string
{
    case Stationery = 'stationery';
    case PrintedForms = 'printed_forms';
    case IctConsumables = 'ict_consumables';
    case Cleaning = 'cleaning';
    case Furniture = 'furniture';
    case Electrical = 'electrical';
    case NumberPlates = 'number_plates';
    case Uniforms = 'uniforms';
    case Kitchen = 'kitchen';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Stationery => 'Stationery',
            self::PrintedForms => 'Printed forms and receipt booklets',
            self::IctConsumables => 'ICT consumables (toner, ink, accessories)',
            self::Cleaning => 'Cleaning and toiletries',
            self::Furniture => 'Furniture and fittings',
            self::Electrical => 'Electrical items',
            self::NumberPlates => 'Number plates',
            self::Uniforms => 'Uniforms and identity cards',
            self::Kitchen => 'Kitchen and refreshments',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
