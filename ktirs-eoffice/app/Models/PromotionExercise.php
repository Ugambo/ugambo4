<?php

namespace App\Models;

use App\Enums\PromotionExerciseStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** The year's promotion exercise: HR lists and recommends, the EC approves, HR puts it on the records. */
class PromotionExercise extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['effective_on'];

    protected $fillable = ['year', 'effective_on', 'status', 'notes', 'created_by'];

    protected function casts(): array
    {
        return [
            'status' => PromotionExerciseStatus::class, 'effective_on' => 'date', 'year' => 'integer',
            'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'implemented_at' => 'datetime',
        ];
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(PromotionCandidate::class);
    }

    public function events(): MorphMany
    {
        return $this->morphMany(HrEvent::class, 'subject')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function implementer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'implemented_by');
    }
}
