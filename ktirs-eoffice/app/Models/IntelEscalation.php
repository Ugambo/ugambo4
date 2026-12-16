<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A case taken to someone above (the EC, an ED, a Director) or to a body outside the Service. */
class IntelEscalation extends Model
{
    protected $guarded = ['id'];

    public const BODIES = ['Nigeria Police Force', 'EFCC', 'ICPC', 'DSS', 'Court', 'Federal Inland Revenue Service'];

    public const STATUSES = ['sent' => 'Sent', 'acknowledged' => 'Acknowledged', 'actioned' => 'Action taken'];

    protected function casts(): array
    {
        return ['acknowledged_at' => 'datetime', 'actioned_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public function intelCase(): BelongsTo
    {
        return $this->belongsTo(IntelCase::class);
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function escalator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'escalated_by');
    }

    public function toName(): string
    {
        return $this->toUser ? $this->toUser->name.($this->toUser->designation ? ', '.$this->toUser->designation : '') : (string) $this->to_body;
    }

    public function isInternal(): bool
    {
        return $this->to_user_id !== null;
    }
}
