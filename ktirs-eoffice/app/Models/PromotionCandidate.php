<?php

namespace App\Models;

use App\Enums\PromotionCandidateStatus;
use App\Enums\Rank;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** An officer on a promotion exercise: where they stand (years on grade, appraisals, open cases), the examination, HR's recommendation and the EC's decision. */
class PromotionCandidate extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['on_grade_since'];

    protected $fillable = [
        'promotion_exercise_id', 'staff_record_id', 'user_id', 'directorate_id', 'department_id', 'status',
        'from_grade', 'from_step', 'from_designation', 'from_rank', 'on_grade_since', 'years_on_grade', 'appraisal_score', 'appraisals_counted',
        'open_cases', 'eligible', 'shortfalls', 'added_by_hr', 'exam_score', 'to_grade', 'to_designation', 'to_rank', 'hr_note',
    ];

    protected function casts(): array
    {
        return [
            'status' => PromotionCandidateStatus::class, 'on_grade_since' => 'date', 'years_on_grade' => 'decimal:1', 'appraisal_score' => 'decimal:2',
            'exam_score' => 'decimal:2', 'eligible' => 'boolean', 'added_by_hr' => 'boolean', 'shortfalls' => 'array',
            'from_rank' => Rank::class, 'to_rank' => Rank::class, 'promoted_at' => 'datetime',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(PromotionExercise::class, 'promotion_exercise_id');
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

    public function events(): MorphMany
    {
        return $this->morphMany(HrEvent::class, 'subject')->orderBy('id');
    }

    /** Does the new grade need an examination or interview? */
    public function needsExam(): bool
    {
        return $this->to_grade !== null && $this->to_grade >= (int) Setting::get('promotion_exam_from_grade', 7);
    }

    public function passedExam(): bool
    {
        return $this->exam_score !== null && (float) $this->exam_score >= (float) Setting::get('promotion_pass_mark', 60);
    }

    public static function gradeLabel(?int $grade): string
    {
        return $grade ? 'GL '.str_pad((string) $grade, 2, '0', STR_PAD_LEFT) : '—';
    }
}
