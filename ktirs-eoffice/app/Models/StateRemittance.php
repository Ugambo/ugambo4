<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A payment by Revenue Accounting into the State account (the Consolidated Revenue Fund) for a month's collections. */
class StateRemittance extends Model
{
    use SoftDeletes;

    protected $fillable = ['reference', 'year', 'month', 'paid_on', 'bank', 'account', 'transaction_reference', 'amount', 'tax_head_id', 'source', 'note', 'recorded_by'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'decimal:2', 'year' => 'integer', 'month' => 'integer'];
    }

    public function taxHead(): BelongsTo
    {
        return $this->belongsTo(TaxHead::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** What the money came from: the revenue head, or the source typed in. */
    public function sourceLabel(): string
    {
        return $this->taxHead?->name ?? ($this->source ?: 'All revenue heads');
    }
}
