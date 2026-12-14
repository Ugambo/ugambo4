<?php

namespace App\Models;

use App\Enums\AppraisalCycleStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** The year's appraisal: opened by HR with the dates for the self-assessment and the reporting officers, then closed. */
class AppraisalCycle extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['self_due_on', 'review_due_on'];

    protected $fillable = ['year', 'status', 'self_due_on', 'review_due_on', 'notes', 'created_by'];

    protected function casts(): array
    {
        return [
            'status' => AppraisalCycleStatus::class, 'self_due_on' => 'date', 'review_due_on' => 'date',
            'opened_at' => 'datetime', 'closed_at' => 'datetime', 'year' => 'integer',
        ];
    }

    public function appraisals(): HasMany
    {
        return $this->hasMany(Appraisal::class);
    }

    public function events(): MorphMany
    {
        return $this->morphMany(HrEvent::class, 'subject')->orderBy('id');
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isOpen(): bool
    {
        return $this->status === AppraisalCycleStatus::Open;
    }
}
