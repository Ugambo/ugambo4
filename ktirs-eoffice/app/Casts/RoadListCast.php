<?php

namespace App\Casts;

use App\Models\RoadListItem;
use BackedEnum;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** Stores a road taxes list entry's code, and reads it back as the entry: `'kind' => RoadListCast::class.':paper'`. */
class RoadListCast implements CastsAttributes
{
    public function __construct(private string $list) {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?RoadListItem
    {
        return $value === null || $value === '' ? null : RoadListItem::entry($this->list, (string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return match (true) {
            $value === null || $value === '' => null,
            $value instanceof RoadListItem => $value->code,
            $value instanceof BackedEnum => (string) $value->value,
            default => (string) $value,
        };
    }
}
