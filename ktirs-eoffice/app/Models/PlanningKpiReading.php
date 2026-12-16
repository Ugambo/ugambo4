<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The figure an indicator reached in one period, against the target that applied then. */
class PlanningKpiReading extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['period_ends_on'];

    protected $fillable = ['period', 'period_ends_on', 'actual', 'target', 'note', 'recorded_by'];

    protected function casts(): array
    {
        return ['actual' => 'decimal:2', 'target' => 'decimal:2', 'period_ends_on' => 'date'];
    }

    public function kpi(): BelongsTo
    {
        return $this->belongsTo(PlanningKpi::class, 'planning_kpi_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function achievement(): ?float
    {
        return $this->kpi->achievement((float) $this->actual, (float) $this->target);
    }
}
