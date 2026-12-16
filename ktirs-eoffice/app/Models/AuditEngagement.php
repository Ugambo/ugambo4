<?php

namespace App\Models;

use App\Enums\EngagementKind;
use App\Enums\EngagementStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

/** An internal audit of a unit (KTIRS/IAU/ENG/{YEAR}/{SEQ}): from the year's programme, or a special audit. */
class AuditEngagement extends Model
{
    protected $table = 'internal_audit_engagements';

    use StoresPlainDates;

    protected array $plainDates = ['starts_on', 'ends_on'];

    protected $fillable = [
        'number', 'audit_programme_id', 'kind', 'title', 'directorate_id', 'quarter', 'starts_on', 'ends_on', 'objectives', 'lead_id', 'team_ids',
        'status', 'started_at', 'report_summary', 'reported_at', 'closed_at', 'closing_note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'kind' => EngagementKind::class, 'status' => EngagementStatus::class, 'starts_on' => 'date', 'ends_on' => 'date', 'team_ids' => 'array',
            'started_at' => 'datetime', 'reported_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(AuditProgramme::class, 'audit_programme_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function queries(): HasMany
    {
        return $this->hasMany(AuditQuery::class)->orderBy('id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(InternalAuditFinding::class)->orderBy('id');
    }

    /** Risks from the register this audit covers. */
    public function risks(): BelongsToMany
    {
        return $this->belongsToMany(AuditRisk::class, 'audit_engagement_risk', 'audit_engagement_id', 'audit_risk_id')->orderByDesc('score');
    }

    public function papers(): MorphMany
    {
        return $this->morphMany(WorkingPaper::class, 'workable')->orderBy('id');
    }

    public function events(): MorphMany
    {
        return $this->morphMany(InternalAuditEvent::class, 'subject')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** The auditors on it: the lead and the team. @return Collection<int, User> */
    public function team(): Collection
    {
        return User::whereIn('id', array_filter(array_merge([$this->lead_id], (array) $this->team_ids)))->orderBy('name')->get();
    }

    public function isOnTeam(User $user): bool
    {
        return $this->lead_id === $user->id || in_array($user->id, array_map('intval', (array) $this->team_ids), true);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [EngagementStatus::Planned->value, EngagementStatus::Fieldwork->value, EngagementStatus::Reported->value]);
    }

    /** Late: a planned audit whose start date has passed, or fieldwork past its planned end. */
    public function isLate(): bool
    {
        return ($this->status === EngagementStatus::Planned && $this->starts_on?->lt(today()))
            || ($this->status === EngagementStatus::Fieldwork && $this->ends_on?->lt(today()));
    }

    public function periodLabel(): string
    {
        return collect([$this->quarter ? 'Q'.$this->quarter : null,
            $this->starts_on ? $this->starts_on->format('j M').($this->ends_on ? ' – '.$this->ends_on->format('j M Y') : ' '.$this->starts_on->format('Y')) : null])
            ->filter()->join(' · ') ?: '—';
    }
}
