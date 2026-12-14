<?php

namespace App\Models;

use App\Enums\AppraisalRating;
use App\Enums\AppraisalStatus;
use App\Enums\Promotability;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * One officer's appraisal for a year: the self-assessment, the reporting officer's scores and comments, the
 * countersigning officer's view, the officer's signature as seen and HR's completion. The final score is the
 * countersigning officer's, when they change it, else the average of the reporting officer's scores.
 */
class Appraisal extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['acknowledge_due_on'];

    protected $fillable = [
        'appraisal_cycle_id', 'staff_record_id', 'user_id', 'directorate_id', 'department_id', 'grade_level', 'designation', 'status',
        'reporting_officer_id', 'countersigning_officer_id', 'duties', 'achievements', 'difficulties', 'training_needs',
    ];

    protected function casts(): array
    {
        return [
            'status' => AppraisalStatus::class, 'rating' => AppraisalRating::class, 'promotability' => Promotability::class,
            'scores' => 'array', 'countersign_agrees' => 'boolean', 'officer_agrees' => 'boolean',
            'countersign_score' => 'decimal:2', 'score' => 'decimal:2', 'acknowledge_due_on' => 'date',
            'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'countersigned_at' => 'datetime', 'acknowledged_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(AppraisalCycle::class, 'appraisal_cycle_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class, 'staff_record_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function reportingOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporting_officer_id');
    }

    public function countersigningOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'countersigning_officer_id');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function events(): MorphMany
    {
        return $this->morphMany(HrEvent::class, 'subject')->orderBy('id');
    }

    /** @return array<string, string> key => label */
    public static function factors(): array
    {
        return (array) config('eoffice.appraisal_factors', []);
    }

    /** The average of the reporting officer's scores, to two places. */
    public function averageScore(): ?float
    {
        $scores = array_filter(array_map('intval', (array) $this->scores));

        return $scores ? round(array_sum($scores) / count($scores), 2) : null;
    }

    /** The score that counts: the countersigning officer's, if they changed it, else the reporting officer's average. */
    public function finalScore(): ?float
    {
        return $this->countersign_score !== null ? (float) $this->countersign_score : $this->averageScore();
    }

    public function finalRating(): ?AppraisalRating
    {
        $score = $this->finalScore();

        return $score === null ? null : AppraisalRating::fromScore($score);
    }

    /** The date by which the person now holding the form should act. */
    public function dueOn(): ?Carbon
    {
        return match ($this->status) {
            AppraisalStatus::SelfAssessment => $this->cycle?->self_due_on,
            AppraisalStatus::Reporting, AppraisalStatus::Countersigning => $this->cycle?->review_due_on,
            AppraisalStatus::Acknowledging => $this->acknowledge_due_on,
            default => null,
        };
    }

    public function isLate(): bool
    {
        $due = $this->dueOn();

        return $this->status->isOpen() && $due !== null && $due->lt(today());
    }

    /** Who holds the form now. */
    public function holder(): ?User
    {
        return match ($this->status) {
            AppraisalStatus::SelfAssessment, AppraisalStatus::Acknowledging => $this->user,
            AppraisalStatus::Reporting => $this->reportingOfficer,
            AppraisalStatus::Countersigning => $this->countersigningOfficer,
            default => null,
        };
    }
}
