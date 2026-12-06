<?php

namespace App\Models;

use App\Enums\BudgetAdjustmentKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A supplementary budget, a reduction, or one half of a virement. Amount is signed. */
class BudgetAdjustment extends Model
{
    protected $fillable = ['budget_line_id', 'year', 'kind', 'amount', 'reference', 'note', 'group', 'recorded_by'];

    protected function casts(): array
    {
        return ['kind' => BudgetAdjustmentKind::class, 'year' => 'integer', 'amount' => 'decimal:2'];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class, 'budget_line_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** The other half of a virement. */
    public function counterpart(): ?self
    {
        return $this->group ? self::where('group', $this->group)->whereKeyNot($this->id)->with('line.directorate')->first() : null;
    }
}
