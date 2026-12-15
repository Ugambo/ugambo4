<?php

namespace App\Models;

use App\Enums\ActivityStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An activity of the annual plan, owned by a unit, with its indicator, target, quarters and progress. */
class PlanActivity extends Model
{
    protected $fillable = ['directorate_id', 'objective', 'title', 'indicator', 'target', 'starts_quarter', 'ends_quarter', 'budget'];

    protected function casts(): array
    {
        return ['status' => ActivityStatus::class, 'budget' => 'decimal:2', 'last_update_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AnnualPlan::class, 'annual_plan_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(PlanUpdate::class)->latest('id');
    }

    public function quarters(): string
    {
        return $this->starts_quarter === $this->ends_quarter ? 'Q'.$this->starts_quarter : 'Q'.$this->starts_quarter.'–Q'.$this->ends_quarter;
    }

    public function isClosed(): bool
    {
        return in_array($this->status, [ActivityStatus::Done, ActivityStatus::Dropped], true);
    }

    /** Past its last quarter and not done. */
    public function isLate(): bool
    {
        return ! $this->isClosed() && $this->plan->isApproved() && $this->plan->currentQuarter() > $this->ends_quarter;
    }

    /** Running in $quarter of the plan's year. */
    public function runsIn(int $quarter): bool
    {
        return $quarter >= $this->starts_quarter && $quarter <= $this->ends_quarter;
    }
}
