<?php

namespace App\Models;

use App\Enums\TrainingPlanStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** The year's training plan: the programmes HR proposes, approved by the EC. */
class TrainingPlan extends Model
{
    protected $fillable = ['year', 'status', 'notes', 'created_by', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'return_note'];

    protected function casts(): array
    {
        return ['status' => TrainingPlanStatus::class, 'year' => 'integer', 'submitted_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function programmes(): HasMany
    {
        return $this->hasMany(TrainingProgramme::class)->orderBy('starts_on')->orderBy('id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function events(): MorphMany
    {
        return $this->morphMany(TrainingEvent::class, 'subject')->orderBy('id');
    }
}
