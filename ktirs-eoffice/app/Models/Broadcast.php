<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A notice the administrator sent to all staff or to a group, kept as a record. */
class Broadcast extends Model
{
    protected $fillable = ['title', 'message', 'audience', 'audience_value', 'audience_label', 'recipients', 'sent_by'];

    protected function casts(): array
    {
        return ['recipients' => 'integer'];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
