<?php

namespace App\Models;

use App\Enums\NominationStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** An officer's place on a training programme, from the request or nomination to the report back. */
class TrainingNomination extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['report_due_on'];

    protected $fillable = [
        'training_programme_id', 'staff_record_id', 'user_id', 'status', 'reason', 'requested_by', 'recommender_id', 'recommended_by', 'recommended_at',
        'decided_by', 'decided_at', 'decision_note', 'attendance_by', 'report_due_on', 'report', 'reported_at', 'report_accepted_by', 'report_accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => NominationStatus::class, 'report_due_on' => 'date', 'recommended_at' => 'datetime', 'decided_at' => 'datetime',
            'reported_at' => 'datetime', 'report_accepted_at' => 'datetime',
        ];
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(TrainingProgramme::class, 'training_programme_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class, 'staff_record_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function recommender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommender_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function events(): MorphMany
    {
        return $this->morphMany(TrainingEvent::class, 'subject')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isReportOverdue(): bool
    {
        return $this->status === NominationStatus::Attended && $this->report_due_on?->lt(today());
    }
}
