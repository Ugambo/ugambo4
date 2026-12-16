<?php

namespace App\Models;

use App\Enums\FindingRisk;
use App\Enums\FindingStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * An audit finding (KTIRS/IAU/FND/{YEAR}/{SEQ}): what Audit observed, how serious, what it recommends; then the
 * unit's response and the action it agreed, by whom and by when, followed up until Audit verifies and closes it.
 */
class InternalAuditFinding extends Model
{
    protected $table = 'internal_audit_findings';

    use StoresPlainDates;

    protected array $plainDates = ['target_on', 'response_due_on'];

    protected $fillable = [
        'number', 'audit_engagement_id', 'audit_query_id', 'audit_risk_id', 'directorate_id', 'title', 'observation', 'risk', 'recommendation', 'amount_involved',
        'status', 'management_response', 'agreed_action', 'owner_id', 'target_on', 'response_due_on', 'responded_at', 'implemented_at',
        'closed_at', 'closed_by', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'risk' => FindingRisk::class, 'status' => FindingStatus::class, 'amount_involved' => 'decimal:2', 'target_on' => 'date',
            'response_due_on' => 'date', 'responded_at' => 'datetime', 'implemented_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(AuditEngagement::class, 'audit_engagement_id');
    }

    public function auditQuery(): BelongsTo
    {
        return $this->belongsTo(AuditQuery::class, 'audit_query_id');
    }

    /** The register risk this finding bears on, if any. */
    public function auditRisk(): BelongsTo
    {
        return $this->belongsTo(AuditRisk::class, 'audit_risk_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function events(): MorphMany
    {
        return $this->morphMany(InternalAuditEvent::class, 'subject')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, FindingStatus::open()));
    }

    /** Overdue: no response by the date, or the agreed action not done by its target date. */
    public function scopeOverdue(Builder $query): Builder
    {
        $today = today()->toDateString();

        return $query->where(fn ($q) => $q->where(fn ($q) => $q->where('status', FindingStatus::Open->value)->where('response_due_on', '<', $today))
            ->orWhere(fn ($q) => $q->where('status', FindingStatus::Responded->value)->where('target_on', '<', $today)));
    }

    public function isOverdue(): bool
    {
        return ($this->status === FindingStatus::Open && $this->response_due_on->lt(today()))
            || ($this->status === FindingStatus::Responded && $this->target_on?->lt(today()));
    }
}
