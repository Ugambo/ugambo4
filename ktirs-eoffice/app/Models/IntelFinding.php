<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A finding on a case, backed by items of evidence, substantiated or not. */
class IntelFinding extends Model
{
    protected $guarded = ['id'];

    public const SEVERITIES = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'];

    public const STATUSES = ['open' => 'Being examined', 'substantiated' => 'Substantiated', 'unsubstantiated' => 'Not substantiated'];

    protected function casts(): array
    {
        return ['evidence_ids' => 'array', 'decided_at' => 'datetime'];
    }

    public function intelCase(): BelongsTo
    {
        return $this->belongsTo(IntelCase::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
