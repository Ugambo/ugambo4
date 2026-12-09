<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in the history of a travel request. */
class TravelEvent extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = [
        'requested' => 'Requested', 'recommended' => 'Recommended', 'approved' => 'Approved', 'rejected' => 'Not approved',
        'advance' => 'Advance paid', 'submitted' => 'Report and retirement sent', 'queried' => 'Retirement returned',
        'retired' => 'Retired', 'cancelled' => 'Cancelled', 'note' => 'Note',
    ];

    protected $fillable = ['travel_request_id', 'kind', 'body', 'user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }
}
