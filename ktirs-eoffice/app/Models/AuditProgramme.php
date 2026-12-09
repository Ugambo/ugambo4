<?php

namespace App\Models;

use App\Enums\ProgrammeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** The year's internal audit programme: the audits planned, unit by unit and quarter by quarter, approved by the EC. */
class AuditProgramme extends Model
{
    protected $table = 'internal_audit_programmes';

    protected $fillable = ['year', 'title', 'notes', 'status', 'submitted_at', 'approved_by', 'approved_at', 'created_by'];

    protected function casts(): array
    {
        return ['status' => ProgrammeStatus::class, 'submitted_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function engagements(): HasMany
    {
        return $this->hasMany(AuditEngagement::class)->orderByRaw('quarter is null')->orderBy('quarter')->orderBy('starts_on')->orderBy('id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): MorphMany
    {
        return $this->morphMany(InternalAuditEvent::class, 'subject')->orderBy('id');
    }
}
