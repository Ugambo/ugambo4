<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in an item's chain of custody. */
class IntelCustody extends Model
{
    protected $table = 'intel_custody';

    protected $guarded = ['id'];

    public const ACTIONS = [
        'received' => 'Received', 'transferred' => 'Handed over', 'examined' => 'Examined', 'returned' => 'Returned to owner',
        'released' => 'Released to another body', 'destroyed' => 'Destroyed',
    ];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime'];
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(IntelEvidence::class, 'intel_evidence_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function label(): string
    {
        return self::ACTIONS[$this->action] ?? ucfirst($this->action);
    }

    public function toName(): ?string
    {
        return $this->toUser?->name ?? $this->to_name;
    }
}
