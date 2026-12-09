<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** For a day trip: the share of the night rate paid, by the kilometres covered there and back. */
class TravelDayBand extends Model
{
    protected $fillable = ['km_from', 'km_to', 'share'];

    protected function casts(): array
    {
        return ['km_from' => 'integer', 'km_to' => 'integer', 'share' => 'integer'];
    }

    public static function forDistance(?int $km): ?self
    {
        if ($km === null) {
            return null;
        }

        return self::where('km_from', '<=', $km)->where(fn ($q) => $q->whereNull('km_to')->orWhere('km_to', '>=', $km))->orderBy('km_from')->first();
    }

    public function rangeLabel(): string
    {
        return $this->km_to === null ? number_format($this->km_from).' km and over' : number_format($this->km_from).'–'.number_format($this->km_to).' km';
    }
}
