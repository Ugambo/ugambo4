<?php

namespace App\Models;

use App\Enums\PlanStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The Service's plan for a year: each unit's activities, approved by the Executive Chairman. */
class AnnualPlan extends Model
{
    protected $fillable = ['year', 'title', 'summary'];

    protected function casts(): array
    {
        return ['status' => PlanStatus::class, 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function activities(): HasMany
    {
        return $this->hasMany(PlanActivity::class)->orderBy('directorate_id')->orderBy('starts_quarter')->orderBy('id');
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [PlanStatus::Draft, PlanStatus::Returned], true);
    }

    public function isApproved(): bool
    {
        return $this->status === PlanStatus::Approved;
    }

    /** The quarter of the plan's year we are in: 0 before it starts, 5 after it ends. */
    public function currentQuarter(): int
    {
        $today = today();
        if ($today->year < $this->year) {
            return 0;
        }

        return $today->year > $this->year ? 5 : (int) ceil($today->month / 3);
    }
}
