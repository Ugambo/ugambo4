<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Why the trip is made; for a day trip, how much of the day allowance it carries. */
class TravelReason extends Model
{
    protected $fillable = ['name', 'day_share', 'active'];

    protected function casts(): array
    {
        return ['day_share' => 'integer', 'active' => 'boolean'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true)->orderBy('name');
    }
}
