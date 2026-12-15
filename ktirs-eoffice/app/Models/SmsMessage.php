<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A text message the e-Office sent (or, with the log driver, would have sent), for the record. */
class SmsMessage extends Model
{
    protected $fillable = ['user_id', 'to', 'body', 'driver', 'status', 'error'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
