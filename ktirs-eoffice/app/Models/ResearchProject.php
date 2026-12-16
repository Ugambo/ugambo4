<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A research project or study by Planning, Research & Statistics (KTIRS/PRSD/RES/2027/0001): proposed, approved,
 * carried out by a lead and team, and closed when its report is accepted.
 */
class ResearchProject extends Model
{
    use StoresPlainDates;

    public const KINDS = [
        'revenue_study' => 'Revenue study', 'taxpayer_survey' => 'Taxpayer survey', 'compliance_study' => 'Compliance study',
        'impact_assessment' => 'Impact assessment', 'policy_research' => 'Policy research', 'internal_evaluation' => 'Internal evaluation',
        'statistical_survey' => 'Statistical survey', 'other' => 'Other',
    ];

    public const STATUSES = [
        'proposed' => ['Waiting for approval', 'bg-gold-100 text-gold-900'],
        'approved' => ['Approved; not started', 'bg-sky-100 text-sky-800'],
        'in_progress' => ['Under way', 'bg-blue-100 text-blue-800'],
        'report_submitted' => ['Report waiting for acceptance', 'bg-gold-100 text-gold-900'],
        'completed' => ['Completed', 'bg-green-100 text-green-800'],
        'rejected' => ['Not approved', 'bg-red-100 text-red-800'],
        'cancelled' => ['Cancelled', 'bg-gray-100 text-gray-600'],
    ];

    public const OPEN = ['proposed', 'approved', 'in_progress', 'report_submitted'];

    protected array $plainDates = ['starts_on', 'ends_on'];

    protected $fillable = ['number', 'title', 'kind', 'directorate_id', 'objectives', 'methodology', 'scope', 'lead_id', 'team_ids',
        'starts_on', 'ends_on', 'budget', 'status', 'findings', 'recommendations', 'created_by'];

    protected function casts(): array
    {
        return ['team_ids' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'budget' => 'decimal:2',
            'decided_at' => 'datetime', 'submitted_at' => 'datetime', 'accepted_at' => 'datetime'];
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function accepter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ResearchEvent::class)->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }

    public function team()
    {
        return User::whereIn('id', $this->team_ids ?? [])->orderBy('name')->get();
    }

    public function isMember(User $user): bool
    {
        return $this->lead_id === $user->id || in_array($user->id, array_map('intval', $this->team_ids ?? []), true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusClasses(): string
    {
        return self::STATUSES[$this->status][1] ?? 'bg-gray-100 text-gray-700';
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function isLate(): bool
    {
        return in_array($this->status, ['approved', 'in_progress'], true) && $this->ends_on && $this->ends_on->lt(today());
    }
}
