<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A step in the history of an audit programme, audit, query or finding, or a message between Audit and the unit. */
class InternalAuditEvent extends Model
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
