<?php

namespace App\Models;

use App\Enums\ObjectionStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A taxpayer's objection to an assessment, and the decision on it. */
class Objection extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['received_on', 'decided_on'];

    protected $fillable = [
        'number', 'assessment_id', 'received_on', 'grounds', 'amount_disputed', 'late', 'status', 'decision', 'decided_on', 'decided_by',
        'revised_assessment_id', 'created_by',
    ];

    protected function casts(): array
    {
        return ['received_on' => 'date', 'decided_on' => 'date', 'amount_disputed' => 'decimal:2', 'late' => 'boolean', 'status' => ObjectionStatus::class];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function revised(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'revised_assessment_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', [ObjectionStatus::Received->value, ObjectionStatus::UnderReview->value]);
    }
}
