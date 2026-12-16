<?php

namespace App\Models;

use App\Enums\ConfirmationStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Confirmation of appointment at the end of probation (KTIRS/HCMD/CNF/{YEAR}/{SEQ}): the head's
 * report on the officer, HR's recommendation and the approver's decision, with the letter. When
 * probation is extended, this record is decided and a new one follows for the extended period.
 */
class Confirmation extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['appointed_on', 'due_on', 'report_due_on', 'effective_on'];

    protected $fillable = [
        'number', 'staff_record_id', 'user_id', 'appointed_on', 'due_on', 'status', 'reporter_id', 'report_requested_at', 'report_due_on',
        'scores', 'report', 'head_recommendation', 'reported_at', 'hr_recommendation', 'hr_note', 'extend_months', 'recommended_by', 'recommended_at',
        'decision', 'decision_note', 'effective_on', 'decided_by', 'decided_at', 'letter_number', 'extensions', 'created_by',
    ];

    /** What the head scores, 1 (poor) to 5 (excellent). */
    public const FACTORS = [
        'conduct' => 'Conduct and discipline',
        'work' => 'Quality and output of work',
        'attendance' => 'Attendance and punctuality',
        'relations' => 'Relations with colleagues and the public',
    ];

    public const SCALE = [1 => 'Poor', 2 => 'Fair', 3 => 'Good', 4 => 'Very good', 5 => 'Excellent'];

    public const OUTCOMES = ['confirm' => 'Confirm the appointment', 'extend' => 'Extend probation', 'not_confirm' => 'Do not confirm'];

    protected function casts(): array
    {
        return [
            'status' => ConfirmationStatus::class, 'appointed_on' => 'date', 'due_on' => 'date', 'report_due_on' => 'date', 'effective_on' => 'date',
            'scores' => 'array', 'report_requested_at' => 'datetime', 'reported_at' => 'datetime', 'recommended_at' => 'datetime', 'decided_at' => 'datetime',
            'extend_months' => 'integer', 'extensions' => 'integer',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class, 'staff_record_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function recommender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommended_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ConfirmationEvent::class)->orderBy('id');
    }

    public function averageScore(): ?float
    {
        $s = array_filter((array) $this->scores, fn ($v) => is_numeric($v));

        return $s ? round(array_sum($s) / count($s), 2) : null;
    }

    public function outcomeLabel(?string $value): string
    {
        return self::OUTCOMES[$value] ?? '—';
    }

    public function decisionLabel(): string
    {
        return match ($this->decision) {
            'confirm' => 'Confirmed',
            'extend' => 'Probation extended',
            'not_confirm' => 'Not confirmed',
            default => $this->status->label(),
        };
    }

    public function isReportOverdue(): bool
    {
        return $this->status === ConfirmationStatus::ReportRequested && $this->report_due_on?->lt(today());
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ConfirmationStatus::openValues());
    }
}
