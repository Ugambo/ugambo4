<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A step in the history of a Public Relations or Security record (status changes and comments). */
class UnitEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'kind', 'body'];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
