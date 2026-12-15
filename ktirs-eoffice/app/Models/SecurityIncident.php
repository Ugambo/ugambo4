<?php

namespace App\Models;

use App\Enums\IncidentKind;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Models\Concerns\HasUnitTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An incident reported to Security: what happened, the investigation, the police and the outcome. */
class SecurityIncident extends Model
{
    use HasUnitTrail;

    protected $fillable = ['kind', 'severity', 'occurred_at', 'location', 'description', 'persons_involved', 'property_involved'];

    protected function casts(): array
    {
        return ['kind' => IncidentKind::class, 'severity' => IncidentSeverity::class, 'status' => IncidentStatus::class, 'occurred_at' => 'datetime', 'closed_at' => 'datetime', 'police_informed' => 'boolean'];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isSerious(): bool
    {
        return in_array($this->severity, [IncidentSeverity::High, IncidentSeverity::Critical], true);
    }
}
