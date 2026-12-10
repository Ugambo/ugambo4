<?php

namespace App\Models;

use App\Enums\NominationStatus;
use App\Enums\TrainingKind;
use App\Enums\TrainingProgrammeStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A course, conference or workshop in the year's plan (KTIRS/HCMD/TRN/{YEAR}/{SEQ}). */
class TrainingProgramme extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['starts_on', 'ends_on'];

    protected $fillable = [
        'number', 'training_plan_id', 'title', 'kind', 'provider', 'venue', 'starts_on', 'ends_on', 'places', 'cost_per_head', 'target',
        'objectives', 'status', 'added_after_approval', 'coordinator_id', 'cancel_note', 'completed_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'kind' => TrainingKind::class, 'status' => TrainingProgrammeStatus::class, 'starts_on' => 'date', 'ends_on' => 'date',
            'places' => 'integer', 'cost_per_head' => 'decimal:2', 'added_after_approval' => 'boolean', 'completed_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(TrainingPlan::class, 'training_plan_id');
    }

    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_id');
    }

    public function nominations(): HasMany
    {
        return $this->hasMany(TrainingNomination::class);
    }

    public function events(): MorphMany
    {
        return $this->morphMany(TrainingEvent::class, 'subject')->orderBy('id');
    }

    public function placesTaken(): int
    {
        return $this->nominations()->whereIn('status', array_map(fn ($s) => $s->value, array_filter(NominationStatus::cases(), fn ($s) => $s->holdsPlace())))->count();
    }

    public function hasStarted(): bool
    {
        return $this->starts_on->lte(today());
    }

    /** The status as shown: an approved programme that has started is waiting for its attendance. */
    public function stageLabel(): string
    {
        return $this->status === TrainingProgrammeStatus::Open && $this->hasStarted() ? 'Under way or held: attendance to record' : $this->status->label();
    }

    public function dates(): string
    {
        return $this->starts_on->equalTo($this->ends_on) ? $this->starts_on->format('j M Y')
            : $this->starts_on->format('j M').' – '.$this->ends_on->format('j M Y');
    }
}
