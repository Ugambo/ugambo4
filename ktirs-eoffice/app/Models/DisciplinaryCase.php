<?php

namespace App\Models;

use App\Enums\DisciplineCategory;
use App\Enums\DisciplinePenalty;
use App\Enums\DisciplineStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A disciplinary case (KTIRS/HCMD/DSC/{YEAR}/{SEQ}): the query to an officer, their reply, any panel, the
 * decision and any appeal. Seen only by those concerned (see DisciplineAccess).
 */
class DisciplinaryCase extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['reply_due_on', 'hearing_on', 'appeal_due_on'];

    protected $fillable = [
        'number', 'staff_record_id', 'user_id', 'directorate_id', 'department_id', 'category', 'subject', 'allegation', 'status', 'issued_by',
        'reply_due_on', 'reply', 'replied_at', 'reply_recorded_by', 'consideration', 'considered_by', 'considered_at', 'panel_chair_id',
        'hearing_on', 'hearing_time', 'hearing_venue', 'panel_report', 'panel_reported_by', 'panel_reported_at', 'recommended_penalty',
        'decision_level', 'penalty', 'decision', 'decided_by', 'decided_at', 'appeal_due_on', 'appeal', 'appealed_at', 'appeal_outcome',
        'appeal_penalty', 'appeal_decision', 'appeal_decided_by', 'appeal_decided_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'category' => DisciplineCategory::class, 'status' => DisciplineStatus::class, 'penalty' => DisciplinePenalty::class,
            'recommended_penalty' => DisciplinePenalty::class, 'appeal_penalty' => DisciplinePenalty::class,
            'reply_due_on' => 'date', 'hearing_on' => 'date', 'appeal_due_on' => 'date', 'replied_at' => 'datetime', 'considered_at' => 'datetime',
            'panel_reported_at' => 'datetime', 'decided_at' => 'datetime', 'appealed_at' => 'datetime', 'appeal_decided_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public const APPEAL_OUTCOMES = ['upheld' => 'Decision upheld', 'varied' => 'Penalty varied', 'set_aside' => 'Decision set aside'];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class, 'staff_record_id')->withTrashed();
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function considerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'considered_by');
    }

    public function chair(): BelongsTo
    {
        return $this->belongsTo(User::class, 'panel_chair_id');
    }

    public function panel(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'disciplinary_panel_members')->orderBy('name');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function appealDecider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'appeal_decided_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DisciplineEvent::class)->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, DisciplineStatus::open()));
    }

    public function isReplyOverdue(): bool
    {
        return $this->status === DisciplineStatus::Query && $this->reply_due_on->lt(today());
    }

    /** The penalty that stands: the appeal's, if varied or set aside, else the decision's. */
    public function finalPenalty(): ?DisciplinePenalty
    {
        return match ($this->appeal_outcome) {
            'set_aside' => DisciplinePenalty::None,
            'varied' => $this->appeal_penalty,
            default => $this->penalty,
        };
    }

    public static function levelLabel(?string $level): string
    {
        return $level === 'ec' ? 'the Executive Chairman' : 'the head of Human Capital Management';
    }
}
