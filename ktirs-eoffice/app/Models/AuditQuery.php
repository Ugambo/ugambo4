<?php

namespace App\Models;

use App\Enums\AuditQueryStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** An audit query to a unit (KTIRS/IAU/AQ/{YEAR}/{SEQ}), to be answered by a date. */
class AuditQuery extends Model
{
    protected $table = 'internal_audit_queries';

    use StoresPlainDates;

    protected array $plainDates = ['due_on'];

    protected $fillable = [
        'number', 'audit_engagement_id', 'document_id', 'directorate_id', 'addressed_to', 'subject', 'details', 'due_on', 'status', 'reply',
        'replied_at', 'replied_by', 'outcome', 'closed_at', 'closed_by', 'raised_by',
    ];

    protected function casts(): array
    {
        return ['status' => AuditQueryStatus::class, 'due_on' => 'date', 'replied_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(AuditEngagement::class, 'audit_engagement_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function addressee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'addressed_to');
    }

    public function replier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by');
    }

    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(InternalAuditFinding::class);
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
        return $query->where('status', '!=', AuditQueryStatus::Closed->value);
    }

    /** Waiting for the unit's reply past the date. */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', AuditQueryStatus::Issued->value)->where('due_on', '<', today()->toDateString());
    }

    public function isOverdue(): bool
    {
        return $this->status === AuditQueryStatus::Issued && $this->due_on->lt(today());
    }

    public function repliedOnTime(): ?bool
    {
        return $this->replied_at ? $this->replied_at->startOfDay()->lte($this->due_on) : null;
    }
}
