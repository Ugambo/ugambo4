<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A key in the keys register: the room or area it opens and where its spare is kept. */
class SecurityKey extends Model
{
    protected $fillable = ['tag', 'label', 'location', 'copies', 'spare_held_by', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'lost_at' => 'datetime'];
    }

    public function issues(): HasMany
    {
        return $this->hasMany(KeyIssue::class)->latest('issued_at')->latest('id');
    }

    public function currentIssue(): HasOne
    {
        return $this->hasOne(KeyIssue::class)->whereNull('returned_at')->where('lost', false)->latestOfMany('issued_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
