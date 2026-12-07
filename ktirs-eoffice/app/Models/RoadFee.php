<?php

namespace App\Models;

use App\Enums\RoadOffence;
use App\Enums\RoadPaperKind;
use App\Enums\VehicleType;
use Illuminate\Database\Eloquent\Model;

/** One line of the road taxes fee schedule: a paper (or an offence's fine), for one kind of vehicle or any. */
class RoadFee extends Model
{
    protected $fillable = ['item', 'vehicle_type', 'amount', 'validity_months'];

    protected function casts(): array
    {
        return ['vehicle_type' => VehicleType::class, 'amount' => 'decimal:2', 'validity_months' => 'integer'];
    }

    /** The fee for $item and that kind of vehicle, falling back to the line for any vehicle. */
    public static function lookup(string $item, ?VehicleType $type = null): ?self
    {
        $lines = self::where('item', $item)->get();

        return ($type ? $lines->first(fn ($f) => $f->vehicle_type === $type) : null) ?? $lines->first(fn ($f) => $f->vehicle_type === null);
    }

    /** @return array<string, string> */
    public static function itemOptions(): array
    {
        return RoadPaperKind::options() + collect(RoadOffence::cases())->mapWithKeys(fn ($o) => [$o->feeItem() => 'Fine: '.$o->label()])->all();
    }

    public function itemLabel(): string
    {
        return self::itemOptions()[$this->item] ?? $this->item;
    }
}
