<?php

namespace App\Models;

use App\Enums\AuditPlanStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The taxpayers Tax Audit & Compliance means to audit in a year, and why; approved by the Director. */
class AuditPlan extends Model
{
    protected $fillable = ['year', 'title', 'notes'];

    protected function casts(): array
    {
        return ['status' => AuditPlanStatus::class, 'year' => 'integer', 'submitted_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function cases(): HasMany
    {
        return $this->hasMany(AuditCase::class)->orderBy('taxpayer_name');
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [AuditPlanStatus::Draft, AuditPlanStatus::Returned], true);
    }
}
