<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A line in a risk's history: assessed, reviewed (with the ratings then), an update from the department, closed. */
class AuditRiskEvent extends Model
{
    protected $fillable = ['audit_risk_id', 'user_id', 'kind', 'likelihood', 'impact', 'body'];

    public const KINDS = ['created' => 'Assessed', 'review' => 'Reviewed', 'update' => 'Update from the department', 'change' => 'Changed', 'status' => 'Status'];

    public function risk(): BelongsTo
    {
        return $this->belongsTo(AuditRisk::class, 'audit_risk_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }
}
