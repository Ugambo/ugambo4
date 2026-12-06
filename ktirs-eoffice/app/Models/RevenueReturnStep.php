<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in a return's trail: prepared, submitted, verified, queried, resubmitted, accepted. */
class RevenueReturnStep extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['revenue_return_id', 'action', 'user_id', 'note'];

    public const LABELS = [
        'prepared' => 'Prepared',
        'submitted' => 'Submitted',
        'verified' => 'Verified',
        'queried' => 'Queried',
        'accepted' => 'Accepted',
        'reopened' => 'Reopened',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->action] ?? ucfirst($this->action);
    }
}
