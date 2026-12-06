<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A budget line's original appropriation for a year. */
class BudgetAllocation extends Model
{
    use LogsActivity;

    protected $fillable = ['budget_line_id', 'year', 'amount', 'set_by'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'amount' => 'decimal:2'];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class, 'budget_line_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['budget_line_id', 'year', 'amount'])->logOnlyDirty()->useLogName('finance');
    }
}
