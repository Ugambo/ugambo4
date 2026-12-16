<?php

namespace App\Models;

use App\Enums\RiskCategory;
use App\Enums\RiskLevel;
use App\Enums\RiskStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An entry in Internal Audit's risk register (KTIRS/IAU/RSK/{YEAR}/{SEQ}): what could go wrong in a
 * department, how likely and how serious (each 1 to 5; the score is the product), the controls in
 * place, what is being done about it and by when, and when it is next reviewed.
 */
class AuditRisk extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['target_on', 'review_on'];

    protected $fillable = [
        'number', 'title', 'description', 'category', 'directorate_id', 'owner_id', 'likelihood', 'impact', 'score', 'controls', 'control_rating',
        'mitigation', 'target_on', 'residual_likelihood', 'residual_impact', 'status', 'review_on', 'last_reviewed_at', 'closing_note', 'closed_at', 'created_by',
    ];

    /** How well the controls in place work. */
    public const CONTROL_RATINGS = ['effective' => 'Effective', 'partial' => 'Partly effective', 'weak' => 'Weak', 'none' => 'No control'];

    public const LIKELIHOOD = [1 => 'Rare', 2 => 'Unlikely', 3 => 'Possible', 4 => 'Likely', 5 => 'Almost certain'];

    public const IMPACT = [1 => 'Insignificant', 2 => 'Minor', 3 => 'Moderate', 4 => 'Major', 5 => 'Severe'];

    protected function casts(): array
    {
        return [
            'category' => RiskCategory::class, 'status' => RiskStatus::class, 'likelihood' => 'integer', 'impact' => 'integer', 'score' => 'integer',
            'residual_likelihood' => 'integer', 'residual_impact' => 'integer', 'target_on' => 'date', 'review_on' => 'date',
            'last_reviewed_at' => 'datetime', 'closed_at' => 'datetime',
        ];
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

    public function events(): HasMany
    {
        return $this->hasMany(AuditRiskEvent::class)->orderBy('id');
    }

    public function engagements(): BelongsToMany
    {
        return $this->belongsToMany(AuditEngagement::class, 'audit_engagement_risk', 'audit_risk_id', 'audit_engagement_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(InternalAuditFinding::class)->orderBy('id');
    }

    public function level(): RiskLevel
    {
        return RiskLevel::fromScore((int) $this->score);
    }

    public function residualScore(): ?int
    {
        return $this->residual_likelihood && $this->residual_impact ? $this->residual_likelihood * $this->residual_impact : null;
    }

    public function residualLevel(): ?RiskLevel
    {
        return ($s = $this->residualScore()) ? RiskLevel::fromScore($s) : null;
    }

    public function isReviewDue(): bool
    {
        return $this->status !== RiskStatus::Closed && $this->review_on !== null && $this->review_on->lte(today());
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', RiskStatus::Closed->value);
    }

    public function scopeLevel(Builder $query, RiskLevel $level): Builder
    {
        return $query->whereBetween('score', $level->range());
    }

    public function scopeReviewDue(Builder $query): Builder
    {
        return $query->open()->whereNotNull('review_on')->where('review_on', '<=', today()->toDateString());
    }
}
